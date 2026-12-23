<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Crypt;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Schema;
use Illuminate\Support\Str;

return new class extends Migration
{
    public function up(): void
    {
        Schema::table('tracking_events', function (Blueprint $table) {
            $table->ulid('public_id')->nullable()->unique();
            $table->string('source', 16)->default('browser');
            $table->longText('user_data')->nullable()->change();
            $table->json('consent')->nullable();
            $table->boolean('is_test')->default(false);
            $table->boolean('is_conversion')->default(false);
            $table->unsignedInteger('duplicate_count')->default(0);
            $table->timestamp('received_at', 3)->nullable();
            $table->timestamp('validated_at', 3)->nullable();
            $table->timestamp('queued_at', 3)->nullable();
            $table->timestamp('processed_at', 3)->nullable();
            $table->timestamp('completed_at', 3)->nullable();
        });
        Schema::table('tracking_events', fn (Blueprint $table) => $table->renameColumn('status', 'processing_status'));

        foreach (DB::table('tracking_events')->orderBy('id')->lazy() as $row) {
            DB::table('tracking_events')->where('id', $row->id)->update([
                'public_id' => (string) Str::ulid(),
                'user_data' => $row->user_data === null ? null : Crypt::encryptString($row->user_data),
                'received_at' => $row->created_at,
                'is_conversion' => in_array($row->event_name, config('tracking.conversion_events'), true),
                'processing_status' => $row->processing_status === 'queued' ? 'stored' : $row->processing_status,
            ]);
        }

        Schema::table('tracking_events', function (Blueprint $table) {
            $table->unique(['website_id', 'event_name', 'event_id'], 'tracking_site_name_event_unique');
            $table->index(['website_id', 'received_at'], 'tracking_site_received_idx');
            $table->index(['processing_status', 'received_at'], 'tracking_status_received_idx');
            $table->index('received_at', 'tracking_received_idx');
        });
        Schema::table('tracking_events', fn (Blueprint $table) => $table->dropUnique('tracking_website_event_unique'));

        Schema::table('event_deliveries', function (Blueprint $table) {
            $table->foreignId('website_id')->nullable()->constrained()->cascadeOnDelete();
            $table->foreignId('integration_id')->nullable()->constrained()->nullOnDelete();
            $table->string('mapped_event_name', 100)->nullable();
            $table->boolean('is_test')->default(false);
            $table->json('request_payload')->nullable();
            $table->string('error_code', 64)->nullable();
            $table->unsignedInteger('duration_ms')->nullable();
            $table->string('platform_request_id')->nullable();
            $table->string('confirmation_status', 24)->nullable()->index();
            $table->timestamp('last_attempt_at')->nullable();
            $table->timestamp('next_retry_at')->nullable();
            $table->index(['status', 'next_retry_at'], 'delivery_retry_idx');
            $table->index(['website_id', 'provider', 'created_at'], 'delivery_site_provider_idx');
        });
        DB::statement('UPDATE event_deliveries SET website_id = (SELECT website_id FROM tracking_events WHERE tracking_events.id = event_deliveries.tracking_event_id)');

        Schema::create('event_mappings', function (Blueprint $table) {
            $table->id();
            $table->foreignId('website_id')->constrained()->cascadeOnDelete();
            $table->foreignId('tracking_pixel_id')->nullable()->constrained()->cascadeOnDelete();
            $table->string('platform', 32);
            $table->string('source_event', 100);
            $table->string('target_event', 100);
            $table->json('conditions')->nullable();
            $table->boolean('is_enabled')->default(true);
            $table->unsignedSmallInteger('priority')->default(100);
            $table->timestamps();
            $table->index(['website_id', 'platform', 'source_event']);
        });

        Schema::create('event_parameters', function (Blueprint $table) {
            $table->id();
            $table->foreignId('event_mapping_id')->constrained()->cascadeOnDelete();
            $table->string('target_key', 100);
            $table->string('source_type', 16);
            $table->string('source_value', 500);
            $table->unsignedSmallInteger('position')->default(0);
            $table->timestamps();
            $table->unique(['event_mapping_id', 'target_key']);
        });

        Schema::create('tracking_rules', function (Blueprint $table) {
            $table->id();
            $table->foreignId('website_id')->constrained()->cascadeOnDelete();
            $table->string('name');
            $table->string('trigger_type', 16);
            $table->string('selector', 500)->nullable();
            $table->string('url_operator', 16)->default('any');
            $table->string('url_value', 500)->nullable();
            $table->string('event_name', 100);
            $table->json('parameters')->nullable();
            $table->decimal('value', 14, 2)->nullable();
            $table->char('currency', 3)->nullable();
            $table->boolean('once_per_page')->default(false);
            $table->boolean('is_enabled')->default(true);
            $table->unsignedSmallInteger('priority')->default(100);
            $table->timestamps();
            $table->index(['website_id', 'is_enabled']);
        });

        Schema::create('tracking_logs', function (Blueprint $table) {
            $table->id();
            $table->foreignId('website_id')->nullable()->constrained()->cascadeOnDelete();
            $table->foreignId('tracking_event_id')->nullable()->constrained()->cascadeOnDelete();
            $table->foreignId('event_delivery_id')->nullable()->constrained()->cascadeOnDelete();
            $table->string('level', 16)->default('info');
            $table->string('stage', 32);
            $table->text('message');
            $table->json('context')->nullable();
            $table->timestamp('created_at', 3)->nullable()->index();
        });

        Schema::create('failed_event_records', function (Blueprint $table) {
            $table->id();
            $table->foreignId('website_id')->constrained()->cascadeOnDelete();
            $table->foreignId('tracking_event_id')->constrained()->cascadeOnDelete();
            $table->foreignId('event_delivery_id')->unique()->constrained()->cascadeOnDelete();
            $table->string('provider', 32);
            $table->string('error_code', 64)->nullable();
            $table->text('error_message');
            $table->boolean('is_retryable')->default(false);
            $table->unsignedSmallInteger('attempts')->default(0);
            $table->timestamp('failed_at');
            $table->timestamp('resolved_at')->nullable();
            $table->string('resolution', 24)->nullable();
            $table->timestamps();
            $table->index(['resolved_at', 'failed_at']);
        });

        Schema::create('analytics_daily', function (Blueprint $table) {
            $table->id();
            $table->date('date');
            $table->foreignId('website_id')->constrained()->cascadeOnDelete();
            $table->string('event_name', 100);
            $table->string('source', 16);
            $table->string('platform', 32)->default('');
            $table->unsignedBigInteger('total')->default(0);
            $table->unsignedBigInteger('delivered')->default(0);
            $table->unsignedBigInteger('failed')->default(0);
            $table->unsignedBigInteger('pending')->default(0);
            $table->unsignedBigInteger('skipped')->default(0);
            $table->unsignedBigInteger('conversions')->default(0);
            $table->unique(['date', 'website_id', 'event_name', 'source', 'platform'], 'analytics_daily_grain_unique');
        });

        Schema::create('analytics_days', function (Blueprint $table) {
            $table->date('date')->primary();
            $table->timestamp('aggregated_at')->nullable();
            $table->boolean('is_dirty')->default(false);
            $table->boolean('is_frozen')->default(false);
        });
    }

    public function down(): void
    {
        foreach (['analytics_days', 'analytics_daily', 'failed_event_records', 'tracking_logs', 'tracking_rules', 'event_parameters', 'event_mappings'] as $table) {
            Schema::dropIfExists($table);
        }

        Schema::table('event_deliveries', function (Blueprint $table) {
            $table->dropForeign(['website_id']);
            $table->dropForeign(['integration_id']);
        });
        Schema::table('event_deliveries', function (Blueprint $table) {
            $table->dropIndex('delivery_retry_idx');
            $table->dropIndex('delivery_site_provider_idx');
            $table->dropIndex(['confirmation_status']);
        });
        Schema::table('event_deliveries', fn (Blueprint $table) => $table->dropColumn([
            'website_id', 'integration_id', 'mapped_event_name', 'is_test', 'request_payload', 'error_code', 'duration_ms',
            'platform_request_id', 'confirmation_status', 'last_attempt_at', 'next_retry_at',
        ]));

        foreach (DB::table('tracking_events')->whereNotNull('user_data')->orderBy('id')->lazy() as $row) {
            DB::table('tracking_events')->where('id', $row->id)->update(['user_data' => Crypt::decryptString($row->user_data)]);
        }

        Schema::table('tracking_events', function (Blueprint $table) {
            $table->unique(['website_id', 'event_id'], 'tracking_website_event_unique');
        });
        Schema::table('tracking_events', function (Blueprint $table) {
            $table->dropUnique('tracking_site_name_event_unique');
            $table->dropUnique(['public_id']);
            $table->dropIndex('tracking_site_received_idx');
            $table->dropIndex('tracking_status_received_idx');
            $table->dropIndex('tracking_received_idx');
        });
        Schema::table('tracking_events', fn (Blueprint $table) => $table->renameColumn('processing_status', 'status'));
        Schema::table('tracking_events', fn (Blueprint $table) => $table->dropColumn([
            'public_id', 'source', 'consent', 'is_test', 'is_conversion', 'duplicate_count', 'received_at',
            'validated_at', 'queued_at', 'processed_at', 'completed_at',
        ]));
        Schema::table('tracking_events', fn (Blueprint $table) => $table->json('user_data')->nullable()->change());
    }
};
