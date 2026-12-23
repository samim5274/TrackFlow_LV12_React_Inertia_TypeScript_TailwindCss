<?php

namespace App\Http\Controllers;

use App\Models\User;
use App\Services\AuditLogger;
use App\Services\Security\Login;
use App\Services\Security\TwoFactor;
use Illuminate\Http\RedirectResponse;
use Illuminate\Http\Request;
use Illuminate\Http\Response;
use Illuminate\Support\Facades\Hash;
use Illuminate\Validation\ValidationException;

class LoginController extends Controller
{
    /** Minutes to enter the second factor after the password. */
    private const CODE_MINUTES = 10;

    public function __construct(private readonly Login $login, private readonly AuditLogger $audit) {}

    public function show(Request $request): Response|RedirectResponse
    {
        return ! User::loginRequired() || $this->login->user($request)
            ? redirect()->route('dashboard')
            : response()->view('login');
    }

    public function store(Request $request): RedirectResponse
    {
        $data = $request->validate(['email' => ['required', 'string', 'max:255'], 'password' => ['required', 'string', 'max:200']]);
        $user = User::query()->accounts()->where('email', $data['email'])->first();

        // Hash even for unknown addresses, so timing does not reveal who has an account.
        $valid = Hash::check($data['password'], $user->password ?? $this->dummyHash());
        if (! $valid || ! $user?->is_active) {
            $this->audit->log('user.sign_in_failed', $user);
            throw ValidationException::withMessages(['email' => __('That email address and password do not match.')]);
        }

        if ($user->hasTwoFactor()) {
            $request->session()->regenerate();
            $request->session()->put('login', ['id' => $user->id, 'at' => now()->getTimestamp()]);

            return redirect()->route('login.code');
        }
        $this->login->start($request, $user);

        return redirect()->intended(route('dashboard'));
    }

    public function code(Request $request): Response|RedirectResponse
    {
        return $this->pending($request) ? response()->view('login-code') : redirect()->route('login');
    }

    public function verify(Request $request, TwoFactor $twoFactor): RedirectResponse
    {
        $data = $request->validate(['code' => ['required', 'string', 'max:20']]);
        if (! $user = $this->pending($request)) {
            return redirect()->route('login');
        }
        if (! $twoFactor->verify($user, $data['code'])) {
            $this->audit->log('user.code_rejected', $user);
            throw ValidationException::withMessages(['code' => __('That code is not correct, or it was already used.')]);
        }
        $this->login->start($request, $user->refresh());

        return redirect()->intended(route('dashboard'));
    }

    public function destroy(Request $request): RedirectResponse|Response
    {
        if ($user = $request->user()) {
            $this->audit->log('user.signed_out', $user);
        }
        $this->login->end($request);

        // The login page is not an Inertia page, so the browser has to load it.
        return $request->header('X-Inertia') ? response('', 409, ['X-Inertia-Location' => route('login')]) : redirect()->route('login');
    }

    private function pending(Request $request): ?User
    {
        $login = $request->session()->get('login');
        if (! is_array($login) || $login['at'] < now()->subMinutes(self::CODE_MINUTES)->getTimestamp()) {
            return null;
        }

        return User::query()->accounts()->where('is_active', true)->find($login['id']);
    }

    private function dummyHash(): string
    {
        static $hash;

        return $hash ??= Hash::make('unknown');
    }
}
