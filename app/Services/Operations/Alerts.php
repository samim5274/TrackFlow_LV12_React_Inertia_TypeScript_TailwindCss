<?php

namespace App\Services\Operations;

use App\Models\AppSetting;
use App\Services\Security\WebhookUrlGuard;
use Illuminate\Mail\Message;
use Illuminate\Support\Facades\Cache;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Http;
use Illuminate\Support\Facades\Log;
use Illuminate\Support\Facades\Mail;
use RuntimeException;
use Throwable;

/**
 * Tells people about problems by email or webhook. Everything is sent in this process:
 * an alert about a stopped queue must not wait in that queue.
 */
class Alerts
{
    public const DEFAULTS = ['enabled' => false, 'emails' => [], 'webhook_url' => null, 'cooldown_hours' => 6, 'failure_rate' => 30, 'quiet_hours' => 6];

    public function __construct(private readonly HealthChecks $checks, private readonly WebhookUrlGuard $guard) {}

    /** @return array<string, mixed> */
    public static function settings(): array
    {
        return AppSetting::read('alerts', self::DEFAULTS);
    }

    /** @return array{new: list<string>, resolved: list<string>} */
    public function run(): array
    {
        $settings = self::settings();
        $nothing = ['new' => [], 'resolved' => []];
        if (! $settings['enabled']) {
            return $nothing;
        }

        // The scheduler and the worker both call this; one at a time.
        $lock = Cache::lock('trackflow:alerts', 120);
        if (! $lock->get()) {
            return $nothing;
        }

        try {
            $problems = $this->checks->problems($settings);
            $states = DB::table('alert_states')->get()->keyBy('key');
            foreach ($problems as $key => $message) {
                DB::table('alert_states')->upsert([['key' => $key, 'message' => mb_substr($message, 0, 500), 'since' => now()]], ['key'], ['message']);
            }
            $remind = now()->subHours($settings['cooldown_hours']);
            $due = array_filter($problems, fn ($key) => ! isset($states[$key]) || $states[$key]->last_sent_at === null || $states[$key]->last_sent_at < $remind, ARRAY_FILTER_USE_KEY);
            $gone = $states->reject(fn ($state) => isset($problems[$state->key]));
            // Nobody heard about these, so there is nothing to take back.
            $recovered = $gone->filter(fn ($state) => $state->last_sent_at !== null)->pluck('message', 'key')->all();

            if (($due || $recovered) && ! $this->send(array_values($due), array_values($recovered), $settings)) {
                return $nothing; // Tried again on the next run.
            }
            DB::table('alert_states')->whereIn('key', array_keys($due))->update(['last_sent_at' => now()]);
            DB::table('alert_states')->whereIn('key', $gone->keys())->delete();

            return ['new' => array_values($due), 'resolved' => array_values($recovered)];
        } finally {
            $lock->release();
        }
    }

    /** Sends a sample to every channel and says what went wrong. @return list<string> */
    public function test(): array
    {
        return $this->deliver('TrackFlow test alert', ['This is a test. Alerts are working.'], [], self::settings());
    }

    /** True when at least one channel accepted it. @param list<string> $problems @param list<string> $resolved @param array<string, mixed> $settings */
    private function send(array $problems, array $resolved, array $settings): bool
    {
        $subject = $problems ? 'TrackFlow: '.count($problems).' problem'.(count($problems) > 1 ? 's' : '') : 'TrackFlow: resolved';
        $errors = $this->deliver($subject, $problems, $resolved, $settings);
        foreach ($errors as $error) {
            Log::error('Alert not sent: '.$error);
        }

        return count($errors) < count($settings['emails']) + ($settings['webhook_url'] ? 1 : 0);
    }

    /** @param list<string> $problems @param list<string> $resolved @param array<string, mixed> $settings @return list<string> Errors. */
    private function deliver(string $subject, array $problems, array $resolved, array $settings): array
    {
        $lines = [...$problems, ...array_map(fn ($m) => "Resolved: {$m}", $resolved)];
        $text = implode("\n", array_map(fn ($line) => "• {$line}", $lines))."\n\n".rtrim((string) (config('tracking.public_url') ?: config('app.url')), '/').'/queue';
        $errors = [];

        foreach ($settings['emails'] as $email) {
            try {
                Mail::raw($text, fn (Message $m) => $m->to($email)->subject($subject));
            } catch (Throwable $e) {
                $errors[] = 'Email: '.class_basename($e).'. Check the MAIL_ settings in .env.';
            }
        }
        if ($settings['webhook_url']) {
            try {
                $target = $this->guard->inspect($settings['webhook_url']);
                $response = Http::connectTimeout(5)->timeout(10)->withOptions($target['options'])
                    // "text" is what Slack and compatible services read.
                    ->post($target['url'], ['text' => "{$subject}\n{$text}", 'problems' => $problems, 'resolved' => $resolved]);
                if (! $response->successful()) {
                    throw new RuntimeException("the address answered HTTP {$response->status()}");
                }
            } catch (Throwable $e) {
                // The address may contain a secret, so connection errors are not repeated.
                $errors[] = 'Webhook: '.($e instanceof RuntimeException || $e instanceof \InvalidArgumentException ? $e->getMessage() : 'could not connect').'.';
            }
        }

        return $errors;
    }
}
