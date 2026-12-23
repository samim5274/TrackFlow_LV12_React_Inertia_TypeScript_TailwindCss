<?php

namespace Tests\Feature;

use App\Models\EventDelivery;
use App\Models\Integration;
use App\Models\TrackingEvent;
use App\Models\Website;
use App\Services\Tracking\DeliveryService;
use App\Services\Tracking\IntegrationService;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Support\Facades\Http;
use Illuminate\Support\Facades\Queue;
use Tests\TestCase;

class DemoDataTest extends TestCase
{
    use RefreshDatabase;

    public function test_demo_data_covers_every_platform_sends_nothing_and_can_be_removed(): void
    {
        Http::preventStrayRequests();
        $mine = $this->website();
        $this->artisan('trackflow:demo --events=150')->assertSuccessful();

        $this->assertSame(150, TrackingEvent::query()->count());
        $this->assertSame(5, EventDelivery::query()->distinct()->count('provider'));
        Http::assertNothingSent();

        // Workers find nothing left to do, and there are no tokens.
        Queue::fake();
        $this->artisan('trackflow:sweep')->assertSuccessful();
        $this->artisan('trackflow:confirm')->expectsOutputToContain('Checked 0')->assertSuccessful();
        Queue::assertNothingPushed();
        $this->assertSame(0, Integration::query()->has('credentials')->count());

        // Retrying or testing by hand sends nothing either, even after the account was edited.
        foreach (Integration::query()->get() as $integration) {
            app(IntegrationService::class)->update($integration, ['name' => $integration->name, 'settings' => ['customer_id' => '1234567890']]);
            $this->assertSame('warning', app(IntegrationService::class)->test($integration->fresh())->status);
            $delivery = EventDelivery::query()->where('integration_id', $integration->id)->where('status', 'delivered')->firstOrFail();
            $delivery->update(['status' => 'pending']);
            app(DeliveryService::class)->attempt($delivery->id);
            $this->assertSame('skipped', $delivery->fresh()->status);
        }
        Http::assertNothingSent();

        $this->artisan('trackflow:demo')->assertFailed();
        $this->artisan('trackflow:demo --remove')->assertSuccessful();
        $this->assertSame([$mine->id], Website::query()->pluck('id')->all());
        $this->assertSame([0, 0, 0], [TrackingEvent::query()->count(), EventDelivery::query()->count(), Integration::query()->count()]);
    }

    public function test_it_refuses_in_production(): void
    {
        $this->app['env'] = 'production';
        $this->artisan('trackflow:demo')->assertFailed();
        $this->assertSame(0, Website::query()->count());
    }
}
