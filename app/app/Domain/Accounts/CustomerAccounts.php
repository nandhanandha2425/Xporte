<?php

namespace App\Domain\Accounts;

use App\Enums\AccountType;
use App\Enums\UserStatus;
use App\Models\CustomerProfile;
use App\Models\User;
use App\Support\Database\DatabaseContext;
use Illuminate\Auth\Events\Registered;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Str;
use SensitiveParameter;

/**
 * Creating customer accounts and confirming their email (docs/plan.md §3, §8.3). Account type and verification are
 * columns only staff or the system may set, so these steps run in the system context after validation.
 */
final class CustomerAccounts
{
    public function __construct(private readonly DatabaseContext $context) {}

    public function emailIsTaken(string $email): bool
    {
        return $this->context->asSystem(
            fn () => User::query()->whereRaw('lower(email) = ?', [Str::lower(trim($email))])->exists(),
        );
    }

    /**
     * @param  array{name: string, email: string, phone?: ?string, company_name?: ?string}  $details
     */
    public function register(array $details, #[SensitiveParameter] string $password): User
    {
        $user = $this->context->asSystem(fn () => DB::transaction(function () use ($details, $password) {
            $user = new User([
                'name' => $details['name'],
                'email' => $details['email'],
                'phone' => $details['phone'] ?? null,
                'password' => $password,
            ]);
            $user->forceFill(['account_type' => AccountType::Customer, 'status' => UserStatus::Active])->save();

            $profile = new CustomerProfile(['company_name' => $details['company_name'] ?? null]);
            $profile->user()->associate($user);
            $profile->save();

            return $user;
        }));

        event(new Registered($user));

        return $user;
    }

    public function markEmailVerified(User $user): void
    {
        if ($user->email_verified_at !== null) {
            return;
        }

        $this->context->asSystem(fn () => $user->forceFill(['email_verified_at' => now()])->save());
    }
}
