<?php

namespace App\Http\Controllers\Dashboard;

use App\Http\Controllers\Controller;
use App\Models\User;
use App\Services\AuditLogger;
use App\Services\Security\TwoFactor;
use Illuminate\Http\RedirectResponse;
use Illuminate\Http\Request;
use Illuminate\Support\Str;
use Illuminate\Validation\Rule;
use Illuminate\Validation\ValidationException;
use Inertia\Inertia;
use Inertia\Response;

/** Owner only. */
class UserController extends Controller
{
    public function __construct(private readonly AuditLogger $audit) {}

    public function index(): Response
    {
        return Inertia::render('Users', [
            'loginRequired' => User::loginRequired(),
            'users' => User::query()->accounts()->orderBy('name')->get()->map(fn (User $u) => [
                'id' => $u->id, 'name' => $u->name, 'email' => $u->email, 'role' => $u->role, 'is_active' => $u->is_active,
                'two_factor' => $u->hasTwoFactor(), 'last_login_at' => $u->last_login_at?->toIso8601String(), 'is_last_owner' => $u->isLastOwner(),
            ]),
        ]);
    }

    public function store(Request $request): RedirectResponse
    {
        // The first account is made on the server, so nobody can claim an open dashboard.
        abort_unless(User::loginRequired(), 403);
        $data = $this->validated($request);
        // A row left from before accounts existed has no role; it becomes this account.
        $user = User::query()->whereNull('role')->firstWhere('email', $data['email']) ?? new User;
        $password = Str::password(16, symbols: false);
        $user->forceFill([...$data, 'password' => $password, 'must_change_password' => true])->save();
        $this->audit->log('user.created', $user, ['role' => $user->role]);
        $this->reveal(__('Temporary password for :name', ['name' => $user->name]), $password);

        return back();
    }

    public function update(Request $request, User $user): RedirectResponse
    {
        abort_unless($user->role, 404);
        $data = $this->validated($request, $user);
        if ($user->isLastOwner() && ($data['role'] !== 'owner' || ! $data['is_active'])) {
            throw ValidationException::withMessages(['role' => __('At least one active owner is needed.')]);
        }
        $user->forceFill($data);
        $changed = array_keys($user->getDirty());
        $user->save();
        $this->audit->log('user.updated', $user, ['fields' => $changed, 'role' => $user->role]);
        $this->toast('User saved.');

        return back();
    }

    /** For someone who lost their password or phone. */
    public function reset(User $user, TwoFactor $twoFactor): RedirectResponse
    {
        abort_unless($user->role, 404);
        $password = Str::password(16, symbols: false);
        $user->forceFill(['password' => $password, 'must_change_password' => true])->save();
        $twoFactor->disable($user);
        $this->audit->log('user.login_reset', $user);
        $this->reveal(__('Temporary password for :name', ['name' => $user->name]), $password);

        return back();
    }

    public function destroy(User $user): RedirectResponse
    {
        abort_unless($user->role, 404);
        if ($user->isLastOwner()) {
            throw ValidationException::withMessages(['role' => __('At least one active owner is needed.')]);
        }
        $this->audit->log('user.deleted', $user);
        $user->delete();
        $this->toast('User deleted. Their entries in the audit log are kept.');

        return back();
    }

    /** @return array<string, mixed> */
    private function validated(Request $request, ?User $user = null): array
    {
        return [
            'is_active' => true,
            ...$request->validate([
                'name' => ['required', 'string', 'max:255'],
                'email' => ['required', 'email', 'max:255', Rule::unique('users')->whereNotNull('role')->ignore($user)],
                'role' => ['required', Rule::in(User::ROLES)],
                'is_active' => ['boolean'],
            ]),
        ];
    }
}
