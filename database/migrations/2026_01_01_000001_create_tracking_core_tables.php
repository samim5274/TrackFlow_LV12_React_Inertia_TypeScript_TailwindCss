
<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

return new class extends Migration
{
    public function up(): void
    {
        /*
        |--------------------------------------------------------------------------
        | Business Accounts
        |--------------------------------------------------------------------------
        */
        Schema::create('business_accounts', function (Blueprint $table) {
            $table->id();
            $table->string('name');
            $table->string('timezone', 64)->default('UTC');
            $table->char('currency', 3)->default('USD');
            $table->boolean('is_active')->default(true);
            $table->timestamps();
        });

        /*
        |--------------------------------------------------------------------------
        | Websites
        |--------------------------------------------------------------------------
        */
        Schema::create('websites', function (Blueprint $table) {
            $table->id();

            $table->foreignId('business_account_id')
                ->constrained('business_accounts')
                ->cascadeOnDelete();

            $table->uuid('public_id')->unique('website_public_id_unique');
            $table->string('name');
            $table->string('domain');
            $table->char('ingest_key_hash', 64);
            $table->json('allowed_origins')->nullable();
            $table->boolean('is_active')->default(true);
            $table->timestamps();

            $table->unique(
                ['business_account_id', 'domain'],
                'website_business_domain_unique'
            );

            $table->index(
                ['domain', 'is_active'],
                'website_domain_active_idx'
            );
        });

        /*
        |--------------------------------------------------------------------------
        | Tracking Destinations
        |--------------------------------------------------------------------------
        */
        Schema::create('tracking_destinations', function (Blueprint $table) {
            $table->id();

            $table->foreignId('website_id')
                ->constrained('websites')
                ->cascadeOnDelete();

            $table->string('provider', 32);
            $table->string('external_id');
            $table->text('access_token')->nullable();
            $table->text('test_code')->nullable();
            $table->json('config')->nullable();
            $table->boolean('is_active')->default(true);
            $table->timestamps();

            $table->index(
                ['website_id', 'provider', 'is_active'],
                'destination_provider_active_idx'
            );
        });

        /*
        |--------------------------------------------------------------------------
        | Tracking Events
        |--------------------------------------------------------------------------
        */
        Schema::create('tracking_events', function (Blueprint $table) {
            $table->id();

            $table->foreignId('website_id')
                ->constrained('websites')
                ->cascadeOnDelete();

            $table->string('event_id', 128);
            $table->string('event_name', 100);
            $table->timestamp('event_time');
            $table->text('event_source_url')->nullable();
            $table->string('action_source', 32)->default('website');
            $table->json('user_data')->nullable();
            $table->json('custom_data')->nullable();
            $table->json('context')->nullable();
            $table->char('payload_hash', 64);
            $table->string('status', 24)->default('queued');
            $table->timestamps();

            $table->unique(
                ['website_id', 'event_id'],
                'tracking_website_event_unique'
            );

            $table->index(
                ['website_id', 'event_name', 'created_at'],
                'tracking_event_lookup_idx'
            );
        });

        /*
        |--------------------------------------------------------------------------
        | Event Deliveries
        |--------------------------------------------------------------------------
        */
        Schema::create('event_deliveries', function (Blueprint $table) {
            $table->id();

            $table->foreignId('tracking_event_id')
                ->constrained('tracking_events')
                ->cascadeOnDelete();

            $table->foreignId('tracking_destination_id')
                ->constrained('tracking_destinations')
                ->cascadeOnDelete();

            $table->string('provider', 32);
            $table->string('status', 24)->default('pending');
            $table->unsignedSmallInteger('http_status')->nullable();
            $table->json('response_body')->nullable();
            $table->unsignedSmallInteger('attempts')->default(0);
            $table->timestamp('delivered_at')->nullable();
            $table->text('last_error')->nullable();
            $table->timestamps();

            $table->unique(
                ['tracking_event_id', 'tracking_destination_id'],
                'evt_delivery_unique'
            );

            $table->index(
                ['status', 'created_at'],
                'delivery_status_idx'
            );
        });
    }

    public function down(): void
    {
        Schema::dropIfExists('event_deliveries');
        Schema::dropIfExists('tracking_events');
        Schema::dropIfExists('tracking_destinations');
        Schema::dropIfExists('websites');
        Schema::dropIfExists('business_accounts');
    }
};
