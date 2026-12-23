<?php

namespace App\Console\Commands;

use App\Models\EventDelivery;
use App\Services\Tracking\Adapters\GoogleAdsAdapter;
use App\Services\Tracking\DeliveryService;
use Illuminate\Console\Command;

class ConfirmDeliveriesCommand extends Command
{
    protected $signature = 'trackflow:confirm';

    protected $description = 'Check the final result of conversions Google processes asynchronously';

    public function handle(GoogleAdsAdapter $google, DeliveryService $deliveries): int
    {
        $pending = EventDelivery::with(['pixel.integration.credentials'])
            ->where('confirmation_status', 'pending')->where('status', 'delivered')
            ->where('delivered_at', '<', now()->subMinutes(15))
            ->orderBy('updated_at')->limit(200)->get();

        foreach ($pending as $delivery) {
            if (! $delivery->pixel || $delivery->delivered_at->lt(now()->subDays(3))) {
                $delivery->update(['confirmation_status' => 'unknown']);

                continue;
            }

            $result = $google->confirm($delivery->pixel->integration, (string) $delivery->platform_request_id);
            match ($result['status']) {
                'confirmed' => $delivery->update(['confirmation_status' => 'confirmed']),
                'rejected' => $deliveries->reject($delivery, $result['message']),
                'pending' => $delivery->touch(),
            };
        }

        $this->info("Checked {$pending->count()} delivery(ies).");

        return self::SUCCESS;
    }
}
