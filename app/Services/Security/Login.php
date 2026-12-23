<?php

namespace App\Services\Security;

use App\Models\User;
use App\Services\AuditLogger;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\Auth;

/** Starts and checks dashboard sessions. */
class Login
{
    private const FINGERPRINT = 'trackflow.password';

    public function __construct(private readonly AuditLogger $audit) {}

    public function start(Request $request, User $user): void
    {
        $request->session()->forget('login');
        Auth::login($user); // Also changes the session ID.
        $this->remember($request, $user);
        $user->forceFill(['last_login_at' => now()])->save();
        $this->audit->log('user.signed_in', $user);
    }

    /** The signed-in user, or null when the session must end. */
    public function user(Request $request): ?User
    {
        $user = Auth::user();

        return $user instanceof User && $user->role && $user->is_active
            // Changing the password ends every other session.
            && hash_equals($this->fingerprint($user), (string) $request->session()->get(self::FINGERPRINT)) ? $user : null;
    }

    public function remember(Request $request, User $user): void
    {
        $request->session()->put(self::FINGERPRINT, $this->fingerprint($user));
    }

    public function end(Request $request): void
    {
        Auth::logout();
        // The access key belongs to the network layer, so it survives signing out.
        $key = $request->session()->get(DashboardAccess::SESSION_KEY);
        $request->session()->invalidate();
        $request->session()->regenerateToken();
        if ($key !== null) {
            $request->session()->put(DashboardAccess::SESSION_KEY, $key);
        }
    }

    private function fingerprint(User $user): string
    {
        return hash_hmac('sha256', $user->id.'|'.$user->password, (string) config('app.key'));
    }
}
