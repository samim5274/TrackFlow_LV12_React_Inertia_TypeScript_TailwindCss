<?php

namespace Tests\Feature;

use App\Models\AuditLog;
use App\Models\DashboardAccessSetting;
use App\Models\User;
use App\Services\Security\TwoFactor;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Support\Facades\Hash;
use Illuminate\Support\Facades\Route;
use Tests\TestCase;

class UserAccountTest extends TestCase
{
    use RefreshDatabase;

    private const PASSWORD = 'correct horse battery';

    private function account(string $role = 'owner', array $extra = []): User
    {
        $user = User::factory()->create(['email' => "{$role}@example.com", 'password' => self::PASSWORD]);
        $user->forceFill(['role' => $role, ...$extra])->save();

        return $user;
    }

    private function signIn(User $user, string $password = self::PASSWORD)
    {
        $this->flushSession();
        $this->app['auth']->forgetGuards();

        return $this->post('/login', ['email' => $user->email, 'password' => $password]);
    }

    public function test_an_existing_install_keeps_working_until_an_owner_is_created(): void
    {
        User::factory()->create(['email' => 'old@example.com']); // A leftover row from the starter project.
        $this->get('/')->assertOk();
        $this->get('/settings')->assertOk();
        $this->get('/users')->assertOk()->assertInertia(fn ($page) => $page->where('loginRequired', false)->has('users', 0));
        $this->get('/login')->assertRedirect('/');
        $this->get('/account')->assertNotFound();
        $this->post('/users', ['name' => 'x', 'email' => 'x@example.com', 'role' => 'owner'])->assertForbidden();

        $this->artisan('trackflow:user owner owner@example.com --name=Owner')
            ->expectsQuestion('New password (at least 10 characters)', self::PASSWORD)
            ->expectsQuestion('Repeat the password', self::PASSWORD)
            ->expectsOutputToContain('Login is now required')->assertSuccessful();

        $this->get('/')->assertRedirect('/login');
        $this->getJson('/logs')->assertUnauthorized();
        $this->signIn(User::firstWhere('email', 'old@example.com'), 'password')->assertSessionHasErrors('email');
        $this->signIn(User::firstWhere('role', 'owner'))->assertRedirect('/');
        $this->get('/')->assertOk();
    }

    public function test_the_command_refuses_weak_or_mismatched_passwords(): void
    {
        foreach ([['short', 'short'], [self::PASSWORD, 'something else']] as [$one, $two]) {
            $this->artisan('trackflow:user owner owner@example.com --name=Owner')
                ->expectsQuestion('New password (at least 10 characters)', $one)->expectsQuestion('Repeat the password', $two)->assertFailed();
        }
        $this->assertFalse(User::loginRequired());
    }

    public function test_network_rules_still_come_first(): void
    {
        $this->account();
        $this->withServerVariables(['REMOTE_ADDR' => '203.0.113.9'])->get('/login')->assertForbidden();
        $this->withServerVariables(['REMOTE_ADDR' => '127.0.0.1']);
        DashboardAccessSetting::create(['mode' => 'lan', 'access_key_enabled' => true, 'access_key_hash' => Hash::make('k')]);
        $this->get('/login')->assertRedirect('/access');
    }

    public function test_wrong_passwords_are_refused_logged_and_limited(): void
    {
        $user = $this->account();
        $first = $this->signIn($user, 'wrong')->assertSessionHasErrors('email');
        $message = session('errors')->first('email');
        $this->post('/login', ['email' => 'nobody@example.com', 'password' => 'wrong']);
        $this->assertSame($message, session('errors')->first('email'), 'Unknown addresses look the same.');
        $this->assertStringNotContainsString('nobody@example.com', AuditLog::all()->toJson());

        foreach (range(1, 4) as $i) {
            $this->post('/login', ['email' => $user->email, 'password' => 'wrong']);
        }
        $this->post('/login', ['email' => $user->email, 'password' => self::PASSWORD])->assertStatus(429);
        $this->assertSame(5, AuditLog::where('action', 'user.sign_in_failed')->where('subject_id', $user->id)->count());
        $first->assertRedirect();
    }

    public function test_two_factor_login(): void
    {
        $user = $this->account();
        $this->signIn($user);
        $this->post('/account/two-factor', ['current_password' => 'wrong'])->assertSessionHasErrors('current_password');
        $this->post('/account/two-factor', ['current_password' => self::PASSWORD])->assertSessionHasNoErrors();
        $this->get('/account')->assertInertia(fn ($page) => $page->has('twoFactor.setup.qr')->has('twoFactor.setup.secret'));
        $secret = $user->refresh()->two_factor_secret;
        $this->assertStringNotContainsString($secret, json_encode($user->getAttributes()), 'Stored encrypted.');

        $code = fn () => TwoFactor::code($secret, intdiv(now()->getTimestamp(), 30));
        $this->put('/account/two-factor', ['code' => '000000'])->assertSessionHasErrors('code');
        $this->put('/account/two-factor', ['code' => $used = $code()])->assertSessionHasNoErrors();
        $recovery = explode("\n", session('inertia.flash_data.secret.value'));
        $this->assertCount(8, $recovery);

        $this->signIn($user)->assertRedirect('/login/code');
        $this->get('/')->assertRedirect('/login');
        $this->post('/login/code', ['code' => $used])->assertSessionHasErrors('code'); // Already used.
        $this->travel(60)->seconds();
        $this->post('/login/code', ['code' => $code()])->assertRedirect('/');
        $this->get('/')->assertOk();

        $this->travel(2)->minutes();
        $this->signIn($user);
        $this->post('/login/code', ['code' => $recovery[0]])->assertRedirect('/');
        $this->travel(2)->minutes();
        $this->signIn($user);
        $this->post('/login/code', ['code' => $recovery[0]])->assertSessionHasErrors('code');
        $this->travel(11)->minutes();
        $this->post('/login/code', ['code' => $code()])->assertRedirect('/login');
    }

    public function test_changing_the_password_ends_other_sessions(): void
    {
        $user = $this->account();
        $this->signIn($user);
        $this->put('/account/password', ['current_password' => self::PASSWORD, 'password' => 'short', 'password_confirmation' => 'short'])->assertSessionHasErrors('password');
        $this->put('/account/password', ['current_password' => self::PASSWORD, 'password' => 'another long one', 'password_confirmation' => 'another long one'])->assertSessionHasNoErrors();
        $this->get('/')->assertOk();

        $user->forceFill(['password' => 'changed on another device'])->save();
        $this->app['auth']->forgetGuards();
        $this->get('/')->assertRedirect('/login');
        $this->assertGuest();
    }

    public function test_a_viewer_can_change_nothing_on_any_route(): void
    {
        $site = $this->website();
        $viewer = $this->account('viewer');
        $this->signIn($viewer);
        $this->get('/')->assertOk()->assertInertia(fn ($page) => $page->where('app.can.manage', false));
        $this->get("/websites/{$site->id}")->assertOk();
        $this->get('/settings')->assertForbidden();
        $this->get('/users')->assertForbidden();

        $allowed = ['account.password', 'account.two-factor.start', 'account.two-factor.confirm', 'account.two-factor.codes', 'account.two-factor.stop', 'mappings.preview', 'test-events.preview', 'access.destroy', 'locale'];
        $checked = 0;
        foreach (Route::getRoutes() as $route) {
            $method = collect($route->methods())->first(fn ($m) => ! in_array($m, ['GET', 'HEAD'], true));
            if (! $method || ! in_array('dashboard', $route->gatherMiddleware(), true) || in_array($route->getName(), $allowed, true)) {
                continue;
            }
            $uri = preg_replace(['/\{uuid\}/', '/\{[a-zA-Z]+\}/'], ['9f1b8c1e-0000-4000-8000-000000000000', (string) $site->id], $route->uri());
            $this->call($method, '/'.$uri)->assertForbidden();
            $checked++;
        }
        $this->assertGreaterThan(30, $checked);
        $this->assertDatabaseHas('websites', ['id' => $site->id]);
    }

    public function test_an_admin_manages_tracking_but_not_people_or_access(): void
    {
        $admin = $this->account('admin');
        $this->signIn($admin);
        $this->post('/websites', ['name' => 'New', 'url' => 'https://new.example', 'timezone' => 'Asia/Dhaka', 'currency' => 'BDT'])->assertSessionHasNoErrors();
        $this->get('/settings')->assertOk();
        $this->get('/users')->assertForbidden();
        $this->post('/settings/access-key')->assertForbidden();
        $this->put("/users/{$admin->id}", ['name' => 'x', 'email' => 'x@example.com', 'role' => 'owner'])->assertForbidden();
        $this->assertSame([$admin->id, $admin->name], array_values(AuditLog::where('action', 'website.created')->sole()->only(['user_id', 'user_name'])));
    }

    public function test_an_owner_manages_users(): void
    {
        $owner = $this->account();
        $this->signIn($owner);
        $this->post('/users', ['name' => 'Vera', 'email' => 'vera@example.com', 'role' => 'viewer'])->assertSessionHasNoErrors();
        $temporary = session('inertia.flash_data.secret.value');
        $vera = User::firstWhere('email', 'vera@example.com');
        $this->put("/users/{$owner->id}", ['name' => 'O', 'email' => 'owner@example.com', 'role' => 'admin'])->assertSessionHasErrors('role');
        $this->delete("/users/{$owner->id}")->assertSessionHasErrors('role');

        $this->signIn($vera, $temporary)->assertRedirect('/');
        $this->get('/')->assertRedirect('/account');
        $this->put('/account/password', ['current_password' => $temporary, 'password' => self::PASSWORD, 'password_confirmation' => self::PASSWORD])->assertSessionHasNoErrors();
        $this->get('/')->assertOk();

        $vera->refresh()->forceFill(['is_active' => false])->save();
        $this->app['auth']->forgetGuards();
        $this->get('/')->assertRedirect('/login');
        $this->signIn($vera)->assertSessionHasErrors('email');
    }

    public function test_the_tracking_api_ignores_dashboard_login(): void
    {
        $this->account();
        $site = $this->website();
        $this->collect($site)->assertStatus(202);
        $this->send()->assertStatus(202);
        $this->getJson("/api/v1/sites/{$site->public_id}/config")->assertOk();
    }
}
