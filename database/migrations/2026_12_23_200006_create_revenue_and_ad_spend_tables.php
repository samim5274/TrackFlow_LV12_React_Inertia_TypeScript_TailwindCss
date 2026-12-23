<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Schema;

return new class extends Migration
{
    public function up(): void
    {
        // Purchase totals per day in the currency they were sent in. Kept after raw events are deleted.
        Schema::create('analytics_revenue', function (Blueprint $table) {
            $table->foreignId('website_id')->constrained()->cascadeOnDelete();
            $table->date('date');
            $table->char('currency', 3);
            $table->unsignedInteger('orders');
            $table->decimal('amount', 18, 2);
            $table->primary(['website_id', 'date', 'currency']);
        });
        // Entered by hand or from a CSV file. An empty campaign means the whole platform.
        Schema::create('ad_spend', function (Blueprint $table) {
            $table->id();
            $table->foreignId('website_id')->constrained()->cascadeOnDelete();
            $table->date('date');
            $table->string('platform', 30);
            $table->string('campaign', 150)->default('');
            $table->char('currency', 3);
            $table->decimal('amount', 18, 2);
            $table->timestamps();
            $table->unique(['website_id', 'date', 'platform', 'campaign']);
        });
        // 1 unit of currency = rate units of quote, from this date until the next entry.
        Schema::create('exchange_rates', function (Blueprint $table) {
            $table->id();
            $table->char('currency', 3);
            $table->char('quote', 3);
            $table->date('date');
            $table->decimal('rate', 20, 8);
            $table->timestamps();
            $table->unique(['currency', 'quote', 'date']);
        });

        // Days that still have their raw events are recalculated, which fills their revenue.
        DB::table('analytics_site_days')->where('is_frozen', false)->update(['is_dirty' => true]);
    }

    public function down(): void
    {
        Schema::dropIfExists('exchange_rates');
        Schema::dropIfExists('ad_spend');
        Schema::dropIfExists('analytics_revenue');
    }
};
