<?php

use Illuminate\Contracts\Encryption\DecryptException;
use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Crypt;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Schema;

return new class extends Migration
{
    public function up(): void
    {
        Schema::create('integrations', function (Blueprint $table) {
            $table->id();
            $table->string('name');
            $table->string('platform', 32)->index();
            $table->string('api_version', 16)->nullable();
            $table->json('settings')->nullable();
            $table->boolean('is_active')->default(true);
            $table->string('last_connection_status', 16)->nullable();
            $table->text('last_connection_message')->nullable();
            $table->timestamp('last_connection_at')->nullable();
            $table->timestamp('last_success_at')->nullable();
            $table->timestamp('last_error_at')->nullable();
            $table->text('last_error')->nullable();
            $table->timestamps();
        });

        Schema::create('integration_credentials', function (Blueprint $table) {
            $table->id();
            $table->foreignId('integration_id')->constrained()->cascadeOnDelete();
            $table->string('key', 64);
            $table->text('value');
            $table->string('last_four', 4)->nullable();
            $table->timestamp('rotated_at')->nullable();
            $table->timestamps();
            $table->unique(['integration_id', 'key']);
        });

        Schema::create('tracking_pixels', function (Blueprint $table) {
            $table->id();
            $table->foreignId('integration_id')->constrained()->cascadeOnDelete();
            $table->string('name');
            $table->string('external_id');
            $table->text('test_event_code')->nullable();
            $table->string('mode', 16)->default('production');
            $table->json('settings')->nullable();
            $table->boolean('is_active')->default(true);
            $table->timestamp('last_event_at')->nullable();
            $table->timestamps();
            $table->unique(['integration_id', 'external_id']);
        });

        Schema::create('tracking_pixel_website', function (Blueprint $table) {
            $table->foreignId('tracking_pixel_id')->constrained()->cascadeOnDelete();
            $table->foreignId('website_id')->constrained()->cascadeOnDelete();
            $table->primary(['tracking_pixel_id', 'website_id']);
        });

        Schema::table('event_deliveries', function (Blueprint $table) {
            $table->foreignId('tracking_pixel_id')->nullable()->constrained()->nullOnDelete();
        });

        $this->moveDestinations();

        // MySQL needs an index on tracking_event_id before the composite unique can go.
        Schema::table('event_deliveries', function (Blueprint $table) {
            $table->unique(['tracking_event_id', 'tracking_pixel_id'], 'delivery_event_pixel_unique');
        });
        Schema::table('event_deliveries', function (Blueprint $table) {
            $table->dropForeign(['tracking_destination_id']);
        });
        Schema::table('event_deliveries', function (Blueprint $table) {
            $table->dropUnique('evt_delivery_unique');
        });
        if (Schema::hasIndex('event_deliveries', 'event_deliveries_tracking_destination_id_foreign')) {
            Schema::table('event_deliveries', fn (Blueprint $table) => $table->dropIndex('event_deliveries_tracking_destination_id_foreign'));
        }
        Schema::table('event_deliveries', fn (Blueprint $table) => $table->dropColumn('tracking_destination_id'));
        Schema::drop('tracking_destinations');
    }

    public function down(): void
    {
        Schema::create('tracking_destinations', function (Blueprint $table) {
            $table->id();
            $table->foreignId('website_id')->constrained()->cascadeOnDelete();
            $table->string('provider', 32);
            $table->string('external_id');
            $table->text('access_token')->nullable();
            $table->text('test_code')->nullable();
            $table->json('config')->nullable();
            $table->boolean('is_active')->default(true);
            $table->timestamps();
            $table->index(['website_id', 'provider', 'is_active'], 'destination_provider_active_idx');
        });

        $rows = DB::table('tracking_pixel_website as pw')
            ->join('tracking_pixels as p', 'p.id', '=', 'pw.tracking_pixel_id')
            ->join('integrations as i', 'i.id', '=', 'p.integration_id')
            ->select('pw.website_id', 'pw.tracking_pixel_id', 'i.platform', 'i.id as integration_id', 'p.external_id', 'p.test_event_code', 'p.is_active')
            ->get();

        $map = [];
        foreach ($rows as $row) {
            $map[$row->tracking_pixel_id] = DB::table('tracking_destinations')->insertGetId([
                'website_id' => $row->website_id,
                'provider' => $row->platform,
                'external_id' => $row->external_id,
                'access_token' => DB::table('integration_credentials')
                    ->where(['integration_id' => $row->integration_id, 'key' => 'access_token'])->value('value'),
                'test_code' => $row->test_event_code,
                'is_active' => $row->is_active,
                'created_at' => now(),
                'updated_at' => now(),
            ]);
        }

        Schema::table('event_deliveries', function (Blueprint $table) {
            $table->foreignId('tracking_destination_id')->nullable()->constrained()->cascadeOnDelete();
        });
        foreach ($map as $pixel => $destination) {
            DB::table('event_deliveries')->where('tracking_pixel_id', $pixel)->update(['tracking_destination_id' => $destination]);
        }
        Schema::table('event_deliveries', function (Blueprint $table) {
            $table->unique(['tracking_event_id', 'tracking_destination_id'], 'evt_delivery_unique');
            $table->dropForeign(['tracking_pixel_id']);
        });
        Schema::table('event_deliveries', fn (Blueprint $table) => $table->dropUnique('delivery_event_pixel_unique'));
        if (Schema::hasIndex('event_deliveries', 'event_deliveries_tracking_pixel_id_foreign')) {
            Schema::table('event_deliveries', fn (Blueprint $table) => $table->dropIndex('event_deliveries_tracking_pixel_id_foreign'));
        }
        Schema::table('event_deliveries', fn (Blueprint $table) => $table->dropColumn('tracking_pixel_id'));

        Schema::dropIfExists('tracking_pixel_website');
        Schema::dropIfExists('tracking_pixels');
        Schema::dropIfExists('integration_credentials');
        Schema::dropIfExists('integrations');
    }

    /** One integration per distinct provider and token; one pixel per external ID. */
    private function moveDestinations(): void
    {
        $integrations = [];
        $pixels = [];

        foreach (DB::table('tracking_destinations')->orderBy('id')->get() as $row) {
            $token = $this->plain($row->access_token);
            $code = $this->plain($row->test_code);
            $key = $row->provider.'|'.hash('sha256', (string) $token);

            if (! isset($integrations[$key])) {
                $integrations[$key] = DB::table('integrations')->insertGetId([
                    'name' => ucfirst(str_replace('_', ' ', $row->provider)).' account',
                    'platform' => $row->provider,
                    'is_active' => true,
                    'created_at' => now(),
                    'updated_at' => now(),
                ]);
                if ($token !== null) {
                    DB::table('integration_credentials')->insert([
                        'integration_id' => $integrations[$key],
                        'key' => 'access_token',
                        'value' => Crypt::encryptString($token),
                        'last_four' => substr($token, -4),
                        'created_at' => now(),
                        'updated_at' => now(),
                    ]);
                }
            }

            $pixelKey = $integrations[$key].'|'.$row->external_id;
            $pixels[$pixelKey] ??= DB::table('tracking_pixels')->insertGetId([
                'integration_id' => $integrations[$key],
                'name' => 'Pixel '.$row->external_id,
                'external_id' => $row->external_id,
                'test_event_code' => $code === null ? null : Crypt::encryptString($code),
                // The previous adapter always sent the code when one was present.
                'mode' => $code === null ? 'production' : 'test',
                'is_active' => $row->is_active,
                'created_at' => now(),
                'updated_at' => now(),
            ]);

            DB::table('tracking_pixel_website')->insertOrIgnore([
                'tracking_pixel_id' => $pixels[$pixelKey],
                'website_id' => $row->website_id,
            ]);
            DB::table('event_deliveries')->where('tracking_destination_id', $row->id)
                ->update(['tracking_pixel_id' => $pixels[$pixelKey]]);
        }
    }

    /** Earlier rows may hold plaintext or ciphertext. */
    private function plain(?string $value): ?string
    {
        if ($value === null || $value === '') {
            return null;
        }

        try {
            return Crypt::decryptString($value);
        } catch (DecryptException) {
            return $value;
        }
    }
};
