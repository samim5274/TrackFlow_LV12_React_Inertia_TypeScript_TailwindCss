<?php

namespace Tests\Feature;

use Illuminate\Foundation\Testing\RefreshDatabase;
use Tests\TestCase;

class SecurityHeadersTest extends TestCase
{
    use RefreshDatabase;

    public function test_only_scripts_with_the_page_nonce_may_run(): void
    {
        $response = $this->get('/')->assertOk();
        $policy = $response->headers->get('Content-Security-Policy');
        $this->assertMatchesRegularExpression("/script-src 'self' 'nonce-([A-Za-z0-9]{40})'[^;]*;/", $policy);
        preg_match("/'nonce-(\w+)'/", $policy, $nonce);
        // The JSON block that Inertia reads is data, not a script.
        $this->assertSame(0, preg_match('/<script(?![^>]*nonce="'.$nonce[1].'")(?![^>]*type="application\/json")(?![^>]*src=)/', $response->getContent()));
        $this->assertStringNotContainsString($nonce[1], (string) $this->get('/')->headers->get('Content-Security-Policy'));
        $this->assertStringNotContainsString("script-src 'self' 'unsafe-inline'", $policy);
    }

    public function test_https_is_remembered_only_on_https(): void
    {
        $this->assertNull($this->get('/')->headers->get('Strict-Transport-Security'));
        $this->assertNotNull($this->get('https://localhost/')->headers->get('Strict-Transport-Security'));
    }
}
