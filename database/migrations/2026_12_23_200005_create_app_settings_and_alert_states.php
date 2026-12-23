<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

return new class extends Migration
{
    public function up(): void
    {
        Schema::create('app_settings', function (Blueprint $table) {
            $table->string('key', 100)->primary();
            $table->text('value'); // Encrypted JSON.
            $table->timestamp('updated_at')->nullable();
        });
        Schema::create('alert_states', function (Blueprint $table) {
            $table->string('key', 100)->primary();
            $table->string('message', 500);
            $table->timestamp('since');
            $table->timestamp('last_sent_at')->nullable();
        });
        Schema::table('event_deliveries', fn (Blueprint $table) => $table->index('last_attempt_at', 'delivery_last_attempt_idx'));
    }

    public function down(): void
    {
        Schema::table('event_deliveries', fn (Blueprint $table) => $table->dropIndex('delivery_last_attempt_idx'));
        Schema::dropIfExists('alert_states');
        Schema::dropIfExists('app_settings');
    }
};
