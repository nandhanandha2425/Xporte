<?php

namespace App\Console\Commands;

use App\Auth\PermissionSync;
use App\Auth\Roles;
use App\Enums\AccountType;
use App\Enums\UserStatus;
use App\Models\User;
use App\Support\Database\DatabaseContext;
use Illuminate\Console\Attributes\Description;
use Illuminate\Console\Attributes\Signature;
use Illuminate\Console\Command;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Password;
use Illuminate\Support\Facades\Validator;
use Illuminate\Validation\Rules\Password as PasswordRule;

use function Laravel\Prompts\password;
use function Laravel\Prompts\select;
use function Laravel\Prompts\text;

/**
 * Creates a staff account. The password is typed into a hidden prompt, or, with --send-link (and whenever the command
 * is not interactive), the new admin receives an email link to choose it. Passwords are never accepted as options,
 * so they never appear in shell history or process lists. Two-factor sign-in is set up on first sign-in.
 */
#[Signature('app:create-admin
    {--name= : Full name}
    {--email= : Sign-in email address}
    {--role=super_admin : super_admin, admin, sales, catalog or support}
    {--send-link : Email a link to choose the password instead of asking for it}')]
#[Description('Create a staff account for the admin panel')]
class CreateAdmin extends Command
{
    public function handle(PermissionSync $permissions, DatabaseContext $context): int
    {
        $permissions->sync();

        $name = $this->option('name') ?: text('Full name', required: true, validate: ['name' => 'max:255']);
        $email = $this->option('email') ?: text('Sign-in email', required: true);
        $role = $this->option('role') ?: select('Role', Roles::labels(), default: Roles::SUPER_ADMIN);

        $validator = Validator::make(
            ['name' => $name, 'email' => $email, 'role' => $role],
            [
                'name' => ['required', 'string', 'max:255'],
                'email' => ['required', 'email:rfc,strict', 'max:255'],
                'role' => ['required', 'in:'.implode(',', array_keys(Roles::labels()))],
            ],
        );
        if ($validator->fails()) {
            foreach ($validator->errors()->all() as $error) {
                $this->components->error($error);
            }

            return self::INVALID;
        }

        $exists = $context->asSystem(fn () => User::query()->whereRaw('lower(email) = lower(?)', [$email])->exists());
        if ($exists) {
            $this->components->error('An account with this email already exists. Existing accounts are not changed by this command.');

            return self::FAILURE;
        }

        $sendLink = $this->option('send-link') || ! $this->input->isInteractive();
        $password = $sendLink ? null : $this->askForPassword();
        if (! $sendLink && $password === null) {
            return self::FAILURE;
        }

        $user = $context->asSystem(fn () => DB::transaction(function () use ($name, $email, $role, $password) {
            $user = new User(['name' => $name, 'email' => $email, 'password' => $password]);
            $user->forceFill([
                'account_type' => AccountType::Staff,
                'status' => UserStatus::Active,
                'email_verified_at' => now(),
            ])->save();
            $user->assignRole($role);

            activity('staff')->performedOn($user)->event('created')->log('Staff account created from the console');

            return $user;
        }));

        if ($sendLink) {
            $status = $context->asSystem(fn () => Password::broker()->sendResetLink(['email' => $user->email]));
            if ($status !== Password::RESET_LINK_SENT) {
                $this->components->warn('The account was created, but the password link could not be sent: '.__($status));

                return self::FAILURE;
            }
            $this->components->info("Created {$user->email} ({$role}). A link to choose the password was emailed.");
        } else {
            $this->components->info("Created {$user->email} ({$role}).");
        }
        $this->components->bulletList([
            'Sign in at '.url('/admin/login'),
            'Two-factor sign-in with an authenticator app is set up on first sign-in.',
        ]);

        return self::SUCCESS;
    }

    private function askForPassword(): ?string
    {
        $password = password('Password (hidden)', required: true, hint: 'At least 10 characters with letters and numbers.');
        $confirmation = password('Confirm password', required: true);

        if (! hash_equals($password, $confirmation)) {
            $this->components->error('The passwords do not match.');

            return null;
        }

        $validator = Validator::make(['password' => $password], ['password' => [PasswordRule::defaults()]]);
        if ($validator->fails()) {
            foreach ($validator->errors()->all() as $error) {
                $this->components->error($error);
            }

            return null;
        }

        return $password;
    }
}
