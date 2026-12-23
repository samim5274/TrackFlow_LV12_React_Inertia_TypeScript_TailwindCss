<?php

namespace App\Http\Middleware;

use App\Models\DashboardAccessSetting;
use App\Models\FailedEventRecord;
use App\Models\Website;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\Gate;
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
                'user' => $request->user() ? $request->user()->only(['id', 'name', 'role', 'must_change_password']) : null,
                // Without accounts, everyone who gets past the access settings may do everything.
                'can' => ['manage' => Gate::allows('manage'), 'own' => Gate::allows('own')],
                'open_failures' => FailedEventRecord::query()->whereNull('resolved_at')->count(),
                'websites' => Website::query()->orderBy('name')->get(['id', 'name']),
            ],
        ];
    }
}
