<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Schema;

/** Each website has its own retention and timezone, so each needs its own day state. */
return new class extends Migration
{
    public function up(): void
    {
        Schema::create('analytics_site_days', function (Blueprint $table) {
            $table->foreignId('website_id')->constrained()->cascadeOnDelete();
            $table->date('date');
            $table->timestamp('aggregated_at')->nullable();
            $table->boolean('is_dirty')->default(false);
            $table->boolean('is_frozen')->default(false);
            $table->primary(['website_id', 'date']);
        });
        DB::table('analytics_site_days')->insertUsing(
            ['website_id', 'date', 'aggregated_at', 'is_dirty', 'is_frozen'],
            DB::table('websites')->crossJoin('analytics_days')->select('websites.id', 'date', 'aggregated_at', 'is_dirty', 'is_frozen'),
        );

        Schema::table('tracking_events', function (Blueprint $table) {
            $table->index(['website_id', 'event_id'], 'tracking_site_event_id_idx');
            $table->index(['is_test', 'website_id', 'event_name', 'received_at'], 'tracking_last_seen_idx');
        });
    }

    public function down(): void
    {
        Schema::table('tracking_events', function (Blueprint $table) {
            $table->dropIndex('tracking_last_seen_idx');
            $table->dropIndex('tracking_site_event_id_idx');
        });
        Schema::dropIfExists('analytics_site_days');
    }
};
