<?php

namespace App\Console\Commands;

use App\Models\User;
use App\Services\AuditLogger;
use App\Services\Security\TwoFactor;
use Illuminate\Console\Command;
use Illuminate\Support\Facades\Validator;
use Illuminate\Validation\Rules\Password;

class UserCommand extends Command
{
    protected $signature = 'trackflow:user {action=list : list, owner or reset} {email?} {--name=}';

    protected $description = 'Create an owner (turns login on), reset a lost login, or list accounts';

    public function handle(AuditLogger $audit, TwoFactor $twoFactor): int
    {
        $action = $this->argument('action');
        if ($action === 'list') {
            $this->table(['Name', 'Email', 'Role', 'Active', '2FA'], User::query()->accounts()->orderBy('name')->get()
                ->map(fn (User $u) => [$u->name, $u->email, $u->role, $u->is_active ? 'yes' : 'no', $u->hasTwoFactor() ? 'on' : 'off']));

            return self::SUCCESS;
        }
        if (! in_array($action, ['owner', 'reset'], true)) {
            $this->error('The action must be list, owner or reset.');

            return self::FAILURE;
        }

        $email = $this->argument('email') ?? $this->ask('Email address');
        $user = User::query()->firstWhere('email', $email);
        if ($action === 'reset' && ! $user?->role) {
            $this->error('No account has that email address.');

            return self::FAILURE;
        }

        $first = ! User::loginRequired();
        $name = $this->option('name') ?? $user?->name ?? $this->ask('Name');
        // Asked for, never taken as an argument: arguments end up in the shell history.
        $password = $this->secret('New password (at least 10 characters)');
        $confirmation = $this->secret('Repeat the password');
        $check = Validator::make(
            ['name' => $name, 'email' => $email, 'password' => $password, 'password_confirmation' => $confirmation],
            ['name' => ['required', 'max:255'], 'email' => ['required', 'email', 'max:255'], 'password' => ['required', 'max:200', 'confirmed', Password::min(10)]],
        );
        if ($check->fails()) {
            collect($check->errors()->all())->each(fn ($message) => $this->error($message));

            return self::FAILURE;
        }

        $user ??= new User;
        $user->forceFill(['name' => $name, 'email' => $email, 'password' => $password, 'must_change_password' => false, 'is_active' => true]);
        if ($action === 'owner') {
            $user->role = 'owner';
        }
        $user->save();
        if ($action === 'reset') {
            $twoFactor->disable($user);
        }
        $audit->log($action === 'owner' ? 'user.owner_created' : 'user.login_reset', $user);
        $this->info($action === 'owner' ? "{$email} is an owner." : "The login of {$email} was reset and two-factor login is off.");
        if ($first) {
            $this->warn('Login is now required for everyone who opens the dashboard.');
        }

        return self::SUCCESS;
    }
}
