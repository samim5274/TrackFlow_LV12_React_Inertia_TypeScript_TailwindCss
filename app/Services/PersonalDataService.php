<?php

namespace App\Services;

use App\Models\EventDelivery;
use App\Models\TrackingEvent;
use App\Models\Website;
use App\Services\Tracking\IdentityIndex;
use Illuminate\Database\Eloquent\Builder;
use Illuminate\Support\Collection;

/** Finds and deletes everything stored about one person. */
class PersonalDataService
{
    public function __construct(private readonly IdentityIndex $identities) {}

    /** @return array{events:int, linked:int, first:?string, last:?string, websites:array<string,int>, sent_to:list<string>, unindexed:int} */
    public function find(?string $email, ?string $phone): array
    {
        $ids = $this->ids($email, $phone);
        $all = [...$ids['direct'], ...$ids['linked']];
        $rows = collect(array_chunk($all, 1000))->flatMap(fn ($chunk) => TrackingEvent::query()->whereIn('id', $chunk)->with('website:id,name')->get(['id', 'website_id', 'received_at']));

        return [
            'events' => count($ids['direct']),
            'linked' => count($ids['linked']),
            'first' => $rows->min('received_at')?->toIso8601String(),
            'last' => $rows->max('received_at')?->toIso8601String(),
            'websites' => $rows->countBy(fn ($e) => $e->website->name)->all(),
            'sent_to' => collect(array_chunk($all, 1000))->flatMap(fn ($chunk) => EventDelivery::query()->whereIn('tracking_event_id', $chunk)->where('attempts', '>', 0)->distinct()->pluck('provider'))->unique()->values()->all(),
            'unindexed' => $this->unindexed()->count(),
        ];
    }

    /** Deletes the events with their deliveries, logs and payloads. Daily totals hold no personal data and stay. */
    public function delete(?string $email, ?string $phone): int
    {
        $ids = $this->ids($email, $phone);
        $deleted = 0;
        foreach (array_chunk([...$ids['direct'], ...$ids['linked']], 500) as $chunk) {
            $deleted += TrackingEvent::query()->whereIn('id', $chunk)->delete();
        }

        return $deleted;
    }

    /** Events that still hold identities but cannot be found yet. @return Builder<TrackingEvent> */
    public function unindexed(): Builder
    {
        return TrackingEvent::query()->whereNotNull('user_data')->whereNull('user_keys');
    }

    /** Fills the index for events stored before it existed, or all of them after the key changed. */
    public function index(bool $all = false): int
    {
        $count = 0;
        $query = $all ? TrackingEvent::query()->whereNotNull('user_data') : $this->unindexed();
        $query->with('website:id,tracking_config')->chunkById(500, function (Collection $events) use (&$count) {
            foreach ($events as $event) {
                $columns = $this->identities->columns($event->user_data ?? [], $event->website->trackingConfig()['default_phone_country_code']);
                // An empty list still marks the row as done.
                TrackingEvent::query()->whereKey($event->id)->toBase()->update([...$columns, 'user_keys' => $columns['user_keys'] ?? '']);
                $count++;
            }
        });

        return $count;
    }

    /** @return array{direct: list<int>, linked: list<int>} */
    private function ids(?string $email, ?string $phone): array
    {
        $emailIndex = $email ? $this->identities->email($email) : null;
        // The same local number is stored differently for websites with different country codes.
        $phoneIndexes = $phone ? Website::query()->get(['id', 'tracking_config'])
            ->map(fn (Website $w) => $w->trackingConfig()['default_phone_country_code'])->push(null)->unique()
            ->map(fn ($code) => $this->identities->phone($phone, $code))->filter()->unique()->values()->all() : [];
        if (! $emailIndex && ! $phoneIndexes) {
            return ['direct' => [], 'linked' => []];
        }

        $direct = TrackingEvent::query()->where(fn ($q) => $q
            ->when($emailIndex, fn ($w) => $w->orWhere('email_index', $emailIndex))
            ->when($phoneIndexes, fn ($w) => $w->orWhereIn('phone_index', $phoneIndexes)))
            ->get(['id', 'website_id', 'context']);

        // The same browser's other visits, unless they belong to someone else by name.
        $linked = [];
        foreach ($direct->groupBy('website_id') as $websiteId => $events) {
            foreach ($events->map(fn ($e) => $e->context['client_id'] ?? null)->filter()->unique()->chunk(200) as $visitors) {
                $linked = [...$linked, ...TrackingEvent::query()->where('website_id', $websiteId)->whereNull('email_index')->whereNull('phone_index')
                    ->whereIn('context->client_id', $visitors->values()->all())->pluck('id')->all()];
            }
        }

        return ['direct' => $direct->pluck('id')->all(), 'linked' => $linked];
    }
}
