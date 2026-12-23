<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

/**
 * A user can sign in to the dashboard only with a role. Rows that existed before this
 * migration have none, so upgrading does not switch login on or lock anyone out.
 */
return new class extends Migration
{
    public function up(): void
    {
        Schema::table('users', function (Blueprint $table) {
            $table->string('role', 20)->nullable()->index();
            $table->boolean('is_active')->default(true);
            $table->boolean('must_change_password')->default(false);
            $table->string('locale', 5)->nullable();
            $table->text('two_factor_secret')->nullable();
            $table->text('two_factor_recovery_codes')->nullable();
            $table->timestamp('two_factor_confirmed_at')->nullable();
            $table->unsignedBigInteger('two_factor_last_step')->nullable();
            $table->timestamp('last_login_at')->nullable();
        });
        Schema::table('audit_logs', function (Blueprint $table) {
            $table->foreignId('user_id')->nullable()->constrained()->nullOnDelete();
            // Kept after the account is deleted.
            $table->string('user_name')->nullable();
        });
    }

    public function down(): void
    {
        Schema::table('audit_logs', function (Blueprint $table) {
            $table->dropConstrainedForeignId('user_id');
        });
        Schema::table('audit_logs', fn (Blueprint $table) => $table->dropColumn('user_name'));
        Schema::table('users', fn (Blueprint $table) => $table->dropIndex(['role']));
        Schema::table('users', fn (Blueprint $table) => $table->dropColumn([
            'role', 'is_active', 'must_change_password', 'locale', 'two_factor_secret', 'two_factor_recovery_codes',
            'two_factor_confirmed_at', 'two_factor_last_step', 'last_login_at',
        ]));
    }
};
