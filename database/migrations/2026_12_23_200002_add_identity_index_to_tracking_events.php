<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

/** Existing rows are filled by `php artisan trackflow:index-identities`. */
return new class extends Migration
{
    public function up(): void
    {
        Schema::table('tracking_events', function (Blueprint $table) {
            $table->string('user_keys')->nullable();
            $table->char('email_index', 64)->nullable()->index('tracking_email_idx');
            $table->char('phone_index', 64)->nullable()->index('tracking_phone_idx');
        });
    }

    public function down(): void
    {
        Schema::table('tracking_events', function (Blueprint $table) {
            $table->dropIndex('tracking_email_idx');
            $table->dropIndex('tracking_phone_idx');
        });
        Schema::table('tracking_events', fn (Blueprint $table) => $table->dropColumn(['user_keys', 'email_index', 'phone_index']));
    }
};
