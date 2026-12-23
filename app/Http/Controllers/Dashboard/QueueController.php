<?php

namespace App\Http\Controllers\Dashboard;

use App\Http\Controllers\Controller;
use App\Services\QueueMonitor;
use Illuminate\Http\RedirectResponse;
use Illuminate\Support\Facades\Artisan;
use Inertia\Inertia;
use Inertia\Response;

class QueueController extends Controller
{
    public function index(QueueMonitor $monitor): Response
    {
        return Inertia::render('Queue', ['status' => $monitor->status()]);
    }

    public function retry(string $uuid): RedirectResponse
    {
        Artisan::call('queue:retry', ['id' => [$uuid]]);
        $this->toast('Job queued again.');

        return back();
    }

    public function forget(string $uuid): RedirectResponse
    {
        Artisan::call('queue:forget', ['id' => $uuid]);
        $this->toast('Failed job removed.');

        return back();
    }
}
