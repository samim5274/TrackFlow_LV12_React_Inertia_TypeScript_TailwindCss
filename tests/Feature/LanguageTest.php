<?php

namespace Tests\Feature;

use App\Models\User;
use App\Services\Tracking\ProviderRegistry;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Symfony\Component\Finder\Finder;
use Tests\TestCase;

class LanguageTest extends TestCase
{
    use RefreshDatabase;

    public function test_every_text_has_a_bangla_translation_with_the_same_placeholders(): void
    {
        $ui = json_decode(file_get_contents(resource_path('js/lang/bn.json')), true, flags: JSON_THROW_ON_ERROR);
        $used = [];
        foreach (Finder::create()->in(resource_path('js'))->name(['*.tsx', '*.ts']) as $file) {
            preg_match_all('/\bt[rx]\(\'((?:[^\'\\\\]|\\\\.)*)\'|\bt[rx]\("((?:[^"\\\\]|\\\\.)*)"/', $file->getContents(), $found, PREG_SET_ORDER);
            foreach ($found as $match) {
                $used[] = stripslashes($match[2] ?? $match[1]);
            }
        }
        foreach (app(ProviderRegistry::class)->catalog() as $platform) {
            foreach ([...$platform['credential_fields'], ...$platform['setting_fields'], $platform['pixel_field']] as $field) {
                $used = [...$used, ...array_filter([$field['help'] ?? null, $field['test'] ?? null])];
            }
        }
        $this->assertGreaterThan(700, count(array_unique($used)));
        $this->assertSame([], array_values(array_diff(array_unique($used), array_keys($ui))), 'Missing from resources/js/lang/bn.json');
        foreach ($ui as $english => $bangla) {
            preg_match_all('/\{\d\}/', $bangla, $has);
            $this->assertSame([], array_diff($has[0], preg_match_all('/\{\d\}/', $english, $m) ? $m[0] : []), $bangla);
        }

        $server = json_decode(file_get_contents(lang_path('bn.json')), true, flags: JSON_THROW_ON_ERROR);
        $used = [];
        foreach (Finder::create()->in([app_path('Http'), resource_path('views')])->name('*.php') as $file) {
            preg_match_all('/(?:__|toast|reveal)\(\'((?:[^\'\\\\]|\\\\.)*)\'/', $file->getContents(), $found);
            $used = [...$used, ...array_map(stripslashes(...), $found[1])];
        }
        $this->assertSame([], array_values(array_diff(array_unique($used), array_keys($server))), 'Missing from lang/bn.json');
    }

    public function test_a_browser_can_switch_language(): void
    {
        $this->get('/')->assertSee('<html lang="en">', false);
        $cookie = $this->post('/language', ['locale' => 'bn'])->assertRedirect()->getCookie('trackflow_language');
        $this->withCookie('trackflow_language', $cookie->getValue())->get('/')->assertSee('<html lang="bn">', false);
        $this->withCookie('trackflow_language', 'bn')->post('/websites', [])->assertSessionHasErrors(['name' => 'নাম দিতে হবে।']);
        $this->withCookie('trackflow_language', '../../etc')->get('/')->assertSee('<html lang="en">', false);
        $this->postJson('/language', ['locale' => 'fr'])->assertStatus(422);
    }

    public function test_the_choice_follows_the_account_and_the_api_stays_english(): void
    {
        $user = User::factory()->create();
        $user->forceFill(['role' => 'viewer', 'is_active' => true])->save();
        $this->get('/login')->assertSee('Sign in');
        $this->post('/language', ['locale' => 'bn']);
        $this->actingAs($user)->postJson('/language', ['locale' => 'bn'])->assertJson(['locale' => 'bn']);
        $this->assertSame('bn', $user->fresh()->locale);

        $this->website();
        $this->withHeader('Accept-Language', 'bn')->postJson('/api/v1/events', [], ['Authorization' => 'Bearer wrong'])->assertStatus(401)->assertDontSee('ঠিক');
    }
}
