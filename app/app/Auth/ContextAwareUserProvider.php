<?php

namespace App\Auth;

use App\Support\Database\DatabaseContext;
use Illuminate\Auth\EloquentUserProvider;
use Illuminate\Contracts\Auth\Authenticatable;
use Illuminate\Contracts\Hashing\Hasher;
use Illuminate\Support\Str;
use SensitiveParameter;

/**
 * The Eloquent user provider, run in the system database context.
 *
 * Row-level security hides other people's `users` rows, and before sign-in the request has no user at all. Finding
 * the account for a session, a remember-me cookie or a sign-in attempt, and saving a rehashed password or a new
 * remember token, therefore run as `system`. Everything else a user does runs in their own context.
 */
class ContextAwareUserProvider extends EloquentUserProvider
{
    public function __construct(Hasher $hasher, string $model, private readonly DatabaseContext $context)
    {
        parent::__construct($hasher, $model);
    }

    public function retrieveById($identifier)
    {
        return $this->context->asSystem(fn () => parent::retrieveById($identifier));
    }

    public function retrieveByToken($identifier, #[SensitiveParameter] $token)
    {
        return $this->context->asSystem(fn () => parent::retrieveByToken($identifier, $token));
    }

    public function updateRememberToken(Authenticatable $user, #[SensitiveParameter] $token)
    {
        $this->context->asSystem(fn () => parent::updateRememberToken($user, $token));
    }

    /** @param  array<string, mixed>  $credentials */
    public function retrieveByCredentials(#[SensitiveParameter] array $credentials)
    {
        if (is_string($credentials['email'] ?? null)) {
            $credentials['email'] = Str::lower(trim($credentials['email']));
        }

        return $this->context->asSystem(fn () => parent::retrieveByCredentials($credentials));
    }

    /** @param  array<string, mixed>  $credentials */
    public function rehashPasswordIfRequired(Authenticatable $user, #[SensitiveParameter] array $credentials, bool $force = false)
    {
        $this->context->asSystem(fn () => parent::rehashPasswordIfRequired($user, $credentials, $force));
    }
}
