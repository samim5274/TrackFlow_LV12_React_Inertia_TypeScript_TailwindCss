<?php

namespace Tests\Feature;

use App\Services\Security\WebhookUrlGuard;
use App\Services\Websites\DomainVerifier;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Support\Facades\Http;
use Tests\TestCase;

class DomainVerificationTest extends TestCase
{
    use RefreshDatabase;

    /** @param list<string> $txt @param list<string> $ips */
    private function verifier(array $txt = [], array $ips = ['93.184.216.34']): void
    {
        $this->app->bind(DomainVerifier::class, fn () => new DomainVerifier(new WebhookUrlGuard(fn () => $ips), fn () => $txt));
    }

    public function test_dns_file_and_meta_tag_verify_a_domain(): void
    {
        $site = $this->website();
        $domain = $site->domains()->sole();
        $url = "/websites/{$site->id}/domains/{$domain->id}/verify";

        $this->verifier(["trackflow-verification={$domain->verification_token}"]);
        $this->post($url);
        $this->assertSame('dns', $domain->refresh()->verification_method);

        $this->verifier();
        $token = $domain->verification_token;
        $file = "{$token}\n";
        $home = "<meta name=\"trackflow-verification\" content=\"{$token}\">";
        Http::fake(function ($request) use (&$file, &$home) {
            $body = str_ends_with($request->url(), 'verification.txt') ? $file : $home;

            return Http::response($body, $body === '' ? 404 : 200);
        });
        $this->post($url);
        $this->assertSame('file', $domain->refresh()->verification_method);
        $file = '';
        $this->post($url);
        $this->assertSame('meta', $domain->refresh()->verification_method);
        $home = '<html></html>';
        $this->post($url);
        $this->assertNull($domain->refresh()->verified_at);
        $this->assertNotNull($domain->last_error);
    }

    public function test_verification_never_requests_a_private_address(): void
    {
        $site = $this->website();
        $this->verifier(ips: ['192.168.1.1']);
        $this->post("/websites/{$site->id}/domains/{$site->domains()->value('id')}/verify");
        Http::assertNothingSent();
        $this->assertNull($site->domains()->sole()->verified_at);
    }
}
