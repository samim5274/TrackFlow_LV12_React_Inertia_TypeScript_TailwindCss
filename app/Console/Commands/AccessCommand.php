<?php

namespace App\Console\Commands;

use App\Models\DashboardAccessSetting;
use App\Services\AuditLogger;
use Illuminate\Console\Command;

class AccessCommand extends Command
{
    protected $signature = 'trackflow:access {mode? : public, lan or allowlist} {--ip=* : IPs or CIDRs for allowlist mode} {--disable-key : Turn the access key off}';

    protected $description = 'Show or change dashboard access, for example after a lockout';

    public function handle(AuditLogger $audit): int
    {
        $settings = DashboardAccessSetting::current();
        $mode = $this->argument('mode');

        if ($mode !== null && ! in_array($mode, DashboardAccessSetting::MODES, true)) {
            $this->error('Mode must be public, lan or allowlist.');

            return self::FAILURE;
        }
        if ($mode === 'allowlist' && ! $this->option('ip') && ! $settings->ip_allowlist) {
            $this->error('Allowlist mode needs at least one --ip.');

            return self::FAILURE;
        }

        if ($mode || $this->option('ip') || $this->option('disable-key')) {
            $settings->fill(array_filter([
                'mode' => $mode,
                'ip_allowlist' => $this->option('ip') ?: null,
            ]));
            if ($this->option('disable-key')) {
                $settings->access_key_enabled = false;
            }
            $settings->save();
            $audit->log('access.updated_from_console', $settings, ['mode' => $settings->mode]);
        }

        $this->table(['Mode', 'Allowlist', 'Access key'], [[
            $settings->effectiveMode(), implode(', ', $settings->ip_allowlist ?? []) ?: '—', $settings->access_key_enabled ? 'on' : 'off',
        ]]);

        return self::SUCCESS;
    }
}
