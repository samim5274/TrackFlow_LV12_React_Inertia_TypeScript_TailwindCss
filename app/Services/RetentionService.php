<?php

namespace App\Services;

use App\Models\TrackingEvent;
use App\Models\Website;
use App\Services\Analytics\AnalyticsAggregator;
use Illuminate\Support\Facades\DB;

class RetentionService
{
    public function __construct(private readonly AnalyticsAggregator $analytics) {}

    /** @return array{events:int, identities:int, logs:int, audit:int} */
    public function prune(?Website $only = null): array
    {
        $totals = ['events' => 0, 'identities' => 0, 'logs' => 0, 'audit' => 0];

        foreach ($only ? [$only] : Website::query()->lazyById() as $website) {
            $keep = $website->retention();
            // Whole reporting days, so a frozen total never describes half a day.
            $eventCutoff = $this->analytics->today($website)->subDays($keep['events_days'])->utc();
            $this->analytics->freezeBefore($website, $eventCutoff);

            do {
                $deleted = TrackingEvent::query()->where('website_id', $website->id)->where('received_at', '<', $eventCutoff)->limit(1000)->delete();
                $totals['events'] += $deleted;
            } while ($deleted === 1000);

            $piiCutoff = now()->subDays($keep['pii_days']);
            $old = fn () => DB::table('tracking_events')->where('website_id', $website->id)
                ->where('received_at', '<', $piiCutoff)->whereNotNull('user_data')->whereNotIn('processing_status', TrackingEvent::PENDING);
            while (($ids = $old()->limit(1000)->pluck('id'))->isNotEmpty()) {
                DB::table('event_deliveries')->whereIn('tracking_event_id', $ids)->update(['request_payload' => null, 'response_body' => null]);
                $this->eraseContext($ids->all());
                $totals['identities'] += DB::table('tracking_events')->whereIn('id', $ids)->update(['user_data' => null, 'email_index' => null, 'phone_index' => null]);
            }

            do {
                $deleted = DB::table('tracking_logs')->where('website_id', $website->id)
                    ->where('created_at', '<', now()->subDays($keep['logs_days']))->limit(5000)->delete();
                $totals['logs'] += $deleted;
            } while ($deleted === 5000);
        }

        if (! $only) {
            $totals['audit'] = DB::table('audit_logs')->where('created_at', '<', now()->subDays(config('tracking.audit_retention_days')))->delete();
        }

        return $totals;
    }

    /** Page titles, referrers and visitor IDs can identify a person; campaign data cannot. @param list<int> $ids */
    private function eraseContext(array $ids): void
    {
        foreach (DB::table('tracking_events')->whereIn('id', $ids)->whereNotNull('context')->get(['id', 'context']) as $row) {
            $context = (array) json_decode($row->context, true);
            $kept = array_diff_key($context, array_flip(['title', 'referrer', 'client_id', 'session_id']));
            if ($kept !== $context) {
                DB::table('tracking_events')->where('id', $row->id)->update(['context' => $kept ? json_encode($kept) : null]);
            }
        }
    }
}
