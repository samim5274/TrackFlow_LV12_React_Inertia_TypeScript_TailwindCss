<?php

namespace App\Http\Middleware;

use App\Models\DashboardAccessSetting;
use App\Models\FailedEventRecord;
use App\Models\Website;
use Illuminate\Http\Request;
use Inertia\Middleware;

class HandleInertiaRequests extends Middleware
{
    protected $rootView = 'app';

    public function share(Request $request): array
    {
        return [
            ...parent::share($request),
            'app' => fn () => [
                'access_mode' => DashboardAccessSetting::current()->effectiveMode(),
                'access_key_enabled' => DashboardAccessSetting::current()->access_key_enabled,
                'open_failures' => FailedEventRecord::query()->whereNull('resolved_at')->count(),
                'websites' => Website::query()->orderBy('name')->get(['id', 'name']),
            ],
        ];
    }
}
