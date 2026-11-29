<?php

namespace App\Console\Commands;

use App\Enums\AdminRole;
use App\Enums\AuditAction;
use App\Models\User;
use App\Vault\Audit\AuditLogger;
use App\Vault\Sso\SsoConfig;
use Illuminate\Console\Attributes\Description;
use Illuminate\Console\Attributes\Signature;
use Illuminate\Console\Command;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Validator;
use Illuminate\Validation\Rules\Password;

use function Laravel\Prompts\password;
use function Laravel\Prompts\text;

#[Signature('vault:create-admin {--name= : Name of the admin} {--email= : Email address of the admin} {--role=owner : Role of the admin: owner, admin or auditor}')]
#[Description('Create an admin account with a password, from the console')]
class CreateAdmin extends Command
{
    /**
     * Create an admin directly. The console is a trusted place, so the email address is verified at once. The password
     * is always read hidden and never printed or logged, which is why this command needs a terminal.
     */
    public function handle(AuditLogger $auditLogger): int
    {
        if (! $this->input->isInteractive()) {
            $this->components->error('This command asks for a password and needs a terminal. Use "vault:install" or an invitation without one.');

            return self::FAILURE;
        }

        $role = AdminRole::tryFrom((string) $this->option('role'));

        if ($role === null || $role === AdminRole::Custom) {
            $this->components->error('The role must be owner, admin or auditor.');

            return self::FAILURE;
        }

        $name = $this->option('name') ?: text('Name', required: true);
        $email = mb_strtolower(trim((string) ($this->option('email') ?: text('Email address', required: true))));

        $validator = Validator::make(
            ['name' => $name, 'email' => $email],
            ['name' => ['required', 'string', 'max:255'], 'email' => ['required', 'string', 'email', 'max:255', 'unique:users,email']],
        );

        if ($validator->fails()) {
            $this->components->error(implode(' ', $validator->errors()->all()));

            return self::FAILURE;
        }

        $plainPassword = password('Password', required: true, validate: fn (string $value): ?string => Validator::make(['password' => $value], ['password' => Password::defaults()])->errors()->first('password') ?: null);

        password('Confirm password', required: true, validate: fn (string $value): ?string => $value === $plainPassword ? null : 'The passwords do not match.');

        $user = DB::transaction(function () use ($name, $email, $plainPassword, $role, $auditLogger): User {
            $user = new User(['name' => $name, 'email' => $email, 'password' => $plainPassword]);
            $user->forceFill([
                'email_verified_at' => now(),
                'role' => $role,
                'is_break_glass' => $role === AdminRole::Owner && app(SsoConfig::class)->enforced(),
            ])->save();

            $auditLogger->record(AuditAction::AdminProvisioned, $user, ['role' => $role->value, 'source' => 'console']);

            return $user;
        });

        $this->components->info("The {$role->value} account for {$user->email} was created.");
        $this->line('They must set up two-factor authentication or a passkey at the first login.');

        return self::SUCCESS;
    }
}
