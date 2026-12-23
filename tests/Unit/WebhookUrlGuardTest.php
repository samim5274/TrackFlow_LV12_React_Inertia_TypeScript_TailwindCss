<?php

namespace Tests\Unit;

use App\Services\Security\WebhookUrlGuard;
use InvalidArgumentException;
use PHPUnit\Framework\Attributes\DataProvider;
use Tests\TestCase;

class WebhookUrlGuardTest extends TestCase
{
    /** @return list<array{string}> */
    public static function blocked(): array
    {
        return array_map(fn ($u) => [$u], [
            'http://hooks.example.com/', 'https://127.0.0.1/', 'https://[::1]/', 'https://10.0.0.5/', 'https://169.254.169.254/latest/meta-data',
            'https://localhost/', 'https://user:pass@hooks.example.com/', 'https://hooks.example.com:22/', 'file:///etc/passwd', 'gopher://x.example/',
            'https://[::ffff:127.0.0.1]/', 'https://100.64.0.1/', 'https://2130706433/', 'https://0x7f.0.0.1/', 'https://',
        ]);
    }

    #[DataProvider('blocked')]
    public function test_unsafe_urls_are_blocked(string $url): void
    {
        $this->expectException(InvalidArgumentException::class);
        (new WebhookUrlGuard)->inspect($url);
    }

    public function test_a_host_with_any_private_answer_is_blocked(): void
    {
        $this->expectException(InvalidArgumentException::class);
        (new WebhookUrlGuard(fn () => ['93.184.216.34', '10.0.0.1']))->inspect('https://rebind.example/');
    }

    public function test_the_connection_is_pinned_to_the_checked_address(): void
    {
        $result = (new WebhookUrlGuard(fn () => ['93.184.216.34']))->inspect('https://hooks.example.com/x');
        $this->assertSame(['hooks.example.com:443:93.184.216.34'], $result['options']['curl'][CURLOPT_RESOLVE]);
        $this->assertFalse($result['options']['allow_redirects']);
    }
}
