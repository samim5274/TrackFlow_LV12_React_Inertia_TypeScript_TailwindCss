<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

return new class extends Migration
{
    public function up(): void
    {
        Schema::table('tracking_rules', function (Blueprint $table) {
            $table->json('url_conditions')->nullable();
            $table->json('destinations')->nullable();
            $table->boolean('stop_others')->default(false);
        });
    }

    public function down(): void
    {
        Schema::table('tracking_rules', fn (Blueprint $table) => $table->dropColumn(['url_conditions', 'destinations', 'stop_others']));
    }
};
