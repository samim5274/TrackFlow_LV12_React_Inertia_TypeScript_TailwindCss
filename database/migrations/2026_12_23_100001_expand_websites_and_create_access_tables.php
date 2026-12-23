<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Schema;
use Illuminate\Support\Str;

return new class extends Migration
{
    public function up(): void
    {
        Schema::table('websites', function (Blueprint $table) {
            $table->string('url', 2048)->nullable();
            $table->text('description')->nullable();
            $table->string('timezone', 64)->default('UTC');
            $table->char('currency', 3)->default('USD');
            $table->string('secret_last_four', 4)->nullable();
            $table->timestamp('secret_rotated_at')->nullable();
            $table->json('attribution_settings')->nullable();
            $table->json('retention_settings')->nullable();
            $table->json('tracking_config')->nullable();
            $table->timestamp('last_event_at')->nullable();
        });

        Schema::create('website_domains', function (Blueprint $table) {
            $table->id();
            $table->foreignId('website_id')->constrained()->cascadeOnDelete();
            $table->string('host', 253);
            $table->boolean('include_subdomains')->default(false);
            $table->boolean('is_primary')->default(false);
            $table->string('verification_token', 64);
            $table->string('verification_method', 16)->nullable();
            $table->timestamp('verified_at')->nullable();
            $table->timestamp('last_checked_at')->nullable();
            $table->string('last_error')->nullable();
            $table->timestamps();
            $table->unique(['website_id', 'host']);
        });

        foreach (DB::table('websites')->get() as $site) {
            $account = DB::table('business_accounts')->find($site->business_account_id);
            $primary = $this->host($site->domain) ?? $site->domain;

            DB::table('websites')->where('id', $site->id)->update([
                'url' => str_contains($site->domain, '://') ? $site->domain : 'https://'.$site->domain,
                'domain' => $primary,
                'timezone' => $account->timezone ?? 'UTC',
                'currency' => $account->currency ?? 'USD',
            ]);

            $extra = array_map(fn ($h) => $this->host((string) $h), json_decode($site->allowed_origins ?? '[]', true) ?: []);
            foreach (array_unique(array_filter([$primary, ...$extra])) as $host) {
                DB::table('website_domains')->insert([
                    'website_id' => $site->id,
                    'host' => $host,
                    'is_primary' => $host === $primary,
                    'verification_token' => Str::random(40),
                    'created_at' => now(),
                    'updated_at' => now(),
                ]);
            }
        }

        Schema::table('websites', fn (Blueprint $table) => $table->dropColumn('allowed_origins'));

        Schema::create('api_keys', function (Blueprint $table) {
            $table->id();
            $table->foreignId('website_id')->constrained()->cascadeOnDelete();
            $table->string('name');
            $table->char('key_hash', 64)->unique();
            $table->string('last_four', 4);
            $table->json('abilities');
            $table->timestamp('last_used_at')->nullable();
            $table->timestamp('expires_at')->nullable();
            $table->timestamp('revoked_at')->nullable();
            $table->timestamps();
        });

        Schema::create('dashboard_access_settings', function (Blueprint $table) {
            $table->id();
            $table->string('mode', 16)->default('lan');
            $table->json('ip_allowlist')->nullable();
            $table->boolean('access_key_enabled')->default(false);
            $table->string('access_key_hash')->nullable();
            $table->string('access_key_last_four', 4)->nullable();
            $table->boolean('accept_website_secret')->default(true);
            $table->boolean('accept_api_keys')->default(true);
            $table->timestamps();
        });

        Schema::create('audit_logs', function (Blueprint $table) {
            $table->id();
            $table->foreignId('website_id')->nullable()->constrained()->nullOnDelete();
            $table->string('action', 64)->index();
            $table->string('subject_type', 64)->nullable();
            $table->unsignedBigInteger('subject_id')->nullable();
            $table->string('subject_label')->nullable();
            $table->string('ip_address', 45)->nullable();
            $table->string('user_agent', 512)->nullable();
            $table->json('changes')->nullable();
            $table->timestamp('created_at')->nullable()->index();
        });
    }

    public function down(): void
    {
        Schema::dropIfExists('audit_logs');
        Schema::dropIfExists('dashboard_access_settings');
        Schema::dropIfExists('api_keys');
        Schema::table('websites', fn (Blueprint $table) => $table->json('allowed_origins')->nullable());

        foreach (DB::table('website_domains')->where('is_primary', false)->get()->groupBy('website_id') as $id => $rows) {
            DB::table('websites')->where('id', $id)->update(['allowed_origins' => json_encode($rows->pluck('host')->all())]);
        }

        Schema::dropIfExists('website_domains');
        Schema::table('websites', fn (Blueprint $table) => $table->dropColumn([
            'url', 'description', 'timezone', 'currency', 'secret_last_four', 'secret_rotated_at',
            'attribution_settings', 'retention_settings', 'tracking_config', 'last_event_at',
        ]));
    }

    private function host(string $value): ?string
    {
        $value = strtolower(trim($value));
        $host = parse_url(str_contains($value, '://') ? $value : 'https://'.$value, PHP_URL_HOST);

        return is_string($host) && $host !== '' ? rtrim($host, '.') : null;
    }
};
