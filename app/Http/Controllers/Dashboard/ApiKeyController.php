<?php

namespace App\Http\Controllers\Dashboard;

use App\Http\Controllers\Controller;
use App\Models\ApiKey;
use App\Models\Website;
use App\Services\AuditLogger;
use App\Services\Websites\WebsiteService;
use Illuminate\Http\RedirectResponse;
use Illuminate\Http\Request;
use Illuminate\Validation\Rule;

class ApiKeyController extends Controller
{
    public function store(Request $request, Website $website, WebsiteService $websites): RedirectResponse
    {
        $data = $request->validate([
            'name' => ['required', 'string', 'max:255'],
            'abilities' => ['required', 'array', 'min:1'],
            'abilities.*' => [Rule::in(ApiKey::ABILITIES), 'distinct'],
            'expires_at' => ['nullable', 'date', 'after:today'],
        ]);
        [, $plain] = $websites->createApiKey($website, $data['name'], $data['abilities'], $data['expires_at'] ?? null);
        $this->toast('API key created.');
        $this->reveal('API key', $plain);

        return back();
    }

    public function destroy(Website $website, ApiKey $apiKey, AuditLogger $audit): RedirectResponse
    {
        $apiKey->update(['revoked_at' => now()]);
        $audit->log('api_key.revoked', $apiKey, websiteId: $website->id);
        $this->toast('API key revoked.');

        return back();
    }
}
