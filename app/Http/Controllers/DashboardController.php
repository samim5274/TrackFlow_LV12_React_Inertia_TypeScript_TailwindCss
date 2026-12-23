<?php

namespace App\Http\Controllers;

use App\Models\BusinessAccount;
use App\Models\EventDelivery;
use App\Models\TrackingEvent;
use Inertia\Inertia;
use Inertia\Response;

class DashboardController extends Controller
{
    public function __invoke(): Response
    {
        return Inertia::render('Dashboard', [
            'stats' => [
                'businesses' => BusinessAccount::where('is_active', true)->count(),
                'events_today' => TrackingEvent::whereDate('created_at', today())->count(),
                'delivered' => EventDelivery::where('status', 'delivered')->whereDate('created_at', today())->count(),
                'failed' => EventDelivery::where('status', 'failed')->whereDate('created_at', today())->count(),
            ],
            'recentEvents' => TrackingEvent::with('website:id,name,domain')
                ->latest()->limit(12)->get([
                    'id','website_id','event_name','event_id','status','created_at'
                ]),
        ]);
    }
}
