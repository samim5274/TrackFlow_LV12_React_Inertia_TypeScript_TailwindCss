<?php

namespace App\Http\Controllers\Dashboard;

use App\Http\Controllers\Controller;
use App\Models\User;
use App\Services\AuditLogger;
use App\Services\Security\Login;
use App\Services\Security\TwoFactor;
use Illuminate\Http\RedirectResponse;
use Illuminate\Http\Request;
use Illuminate\Validation\Rules\Password;
use Illuminate\Validation\ValidationException;
use Inertia\Inertia;
use Inertia\Response;

/** Every signed-in person manages their own password and two-factor login here. */
class AccountController extends Controller
{
    public function __construct(private readonly AuditLogger $audit, private readonly TwoFactor $twoFactor) {}

    public function show(Request $request): Response
    {
        $user = $this->user($request);
        $pending = $user->two_factor_secret && ! $user->hasTwoFactor();

        return Inertia::render('Account', [
            'email' => $user->email,
            'twoFactor' => [
                'enabled' => $user->hasTwoFactor(),
                'recovery_codes_left' => count($user->two_factor_recovery_codes ?? []),
                'setup' => $pending ? ['qr' => $this->twoFactor->qrCode($user), 'secret' => $user->two_factor_secret] : null,
            ],
        ]);
    }

    public function password(Request $request, Login $login): RedirectResponse
    {
        $user = $this->user($request);
        $data = $request->validate([
            'current_password' => ['required', 'current_password'],
            'password' => ['required', 'string', 'max:200', 'confirmed', 'different:current_password', Password::min(10)],
        ]);
        $user->forceFill(['password' => $data['password'], 'must_change_password' => false])->save();
        $login->remember($request, $user);
        $this->audit->log('user.password_changed', $user);
        $this->toast('Password changed. Other devices are signed out.');

        return back();
    }

    public function startTwoFactor(Request $request): RedirectResponse
    {
        $request->validate(['current_password' => ['required', 'current_password']]);
        $user = $this->user($request);
        abort_if($user->hasTwoFactor(), 409);
        $this->twoFactor->begin($user);

        return back();
    }

    public function confirmTwoFactor(Request $request): RedirectResponse
    {
        $data = $request->validate(['code' => ['required', 'string', 'max:10']]);
        $user = $this->user($request);
        if (! $codes = $this->twoFactor->confirm($user, $data['code'])) {
            throw ValidationException::withMessages(['code' => __('That code is not correct, or it was already used.')]);
        }
        $this->audit->log('user.two_factor_enabled', $user);
        $this->reveal('Recovery codes', implode("\n", $codes));

        return back();
    }

    public function recoveryCodes(Request $request): RedirectResponse
    {
        $request->validate(['current_password' => ['required', 'current_password']]);
        $user = $this->user($request);
        abort_unless($user->hasTwoFactor(), 409);
        $this->reveal('Recovery codes', implode("\n", $this->twoFactor->newRecoveryCodes($user)));
        $this->audit->log('user.recovery_codes_replaced', $user);

        return back();
    }

    public function stopTwoFactor(Request $request): RedirectResponse
    {
        $request->validate(['current_password' => ['required', 'current_password']]);
        $user = $this->user($request);
        $this->twoFactor->disable($user);
        $this->audit->log('user.two_factor_disabled', $user);
        $this->toast('Two-factor login is off.');

        return back();
    }

    private function user(Request $request): User
    {
        $user = $request->user();
        abort_unless($user instanceof User, 404); // Login is not in use yet.

        return $user;
    }
}
