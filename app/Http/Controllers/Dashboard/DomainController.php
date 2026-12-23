<?php

namespace App\Http\Controllers\Dashboard;

use App\Http\Controllers\Controller;
use App\Models\Website;
use App\Models\WebsiteDomain;
use App\Services\AuditLogger;
use App\Services\Websites\DomainVerifier;
use App\Services\Websites\WebsiteService;
use Illuminate\Http\RedirectResponse;
use Illuminate\Http\Request;
use Illuminate\Validation\ValidationException;

class DomainController extends Controller
{
    public function __construct(private readonly AuditLogger $audit) {}

    public function store(Request $request, Website $website, WebsiteService $websites): RedirectResponse
    {
        $data = $request->validate(['host' => ['required', 'string', 'max:253'], 'include_subdomains' => ['boolean']]);
        $host = WebsiteService::host($data['host'])
            ?? throw ValidationException::withMessages(['host' => 'Enter a valid domain, for example shop.example.com.']);

        $domain = $websites->addDomain($website, $host, $data['include_subdomains'] ?? false);
        $this->audit->log('domain.added', $domain, websiteId: $website->id);
        $this->toast("{$host} added.");

        return back();
    }

    public function verify(Website $website, WebsiteDomain $domain, DomainVerifier $verifier): RedirectResponse
    {
        $verified = $verifier->verify($domain);
        $this->audit->log($verified ? 'domain.verified' : 'domain.verification_failed', $domain, websiteId: $website->id);
        $this->toast($verified ? "{$domain->host} verified." : (string) $domain->last_error, $verified ? 'success' : 'error');

        return back();
    }

    public function destroy(Website $website, WebsiteDomain $domain): RedirectResponse
    {
        if ($domain->is_primary) {
            $this->toast('The main domain cannot be removed. Change the website URL instead.', 'error');

            return back();
        }
        $this->audit->log('domain.removed', $domain, websiteId: $website->id);
        $domain->delete();
        $this->toast('Domain removed.');

        return back();
    }
}
