<?php

namespace App\Models;

use App\Auth\Roles;
use App\Enums\AccountType;
use App\Enums\UserStatus;
use App\Enums\VendorStatus;
use App\Models\Concerns\GuardsHiddenRowWrites;
use App\Support\Database\DatabaseContext;
use Database\Factories\UserFactory;
use Filament\Auth\MultiFactor\App\Contracts\HasAppAuthentication;
use Filament\Auth\MultiFactor\App\Contracts\HasAppAuthenticationRecovery;
use Filament\Auth\Notifications\ResetPassword as PanelResetPassword;
use Filament\Facades\Filament;
use Filament\Models\Contracts\FilamentUser;
use Filament\Panel;
use Illuminate\Auth\Notifications\ResetPassword as StorefrontResetPassword;
use Illuminate\Database\Eloquent\Casts\Attribute;
use Illuminate\Database\Eloquent\Factories\HasFactory;
use Illuminate\Database\Eloquent\Relations\BelongsTo;
use Illuminate\Database\Eloquent\Relations\HasOne;
use Illuminate\Foundation\Auth\User as Authenticatable;
use Illuminate\Notifications\Notifiable;
use Illuminate\Support\Str;
use LogicException;
use SensitiveParameter;
use Spatie\Permission\Traits\HasRoles;

/**
 * Every account: staff, vendor users and customers (docs/plan.md §3). Guests are password-less customer accounts.
 * Account type, status, vendor link and email verification are changed only by staff or the system; the database
 * enforces this with a column guard (enable_row_level_security migration).
 */
class User extends Authenticatable implements FilamentUser, HasAppAuthentication, HasAppAuthenticationRecovery
{
    /** @use HasFactory<UserFactory> */
    use GuardsHiddenRowWrites, HasFactory, HasRoles, Notifiable;

    /** @var list<string> */
    protected $fillable = ['name', 'email', 'phone', 'password'];

    /** @var list<string> */
    protected $hidden = ['password', 'remember_token', 'app_authentication_secret', 'app_authentication_recovery_codes'];

    private ?VendorStatus $resolvedVendorStatus = null;

    /** @return array<string, string> */
    protected function casts(): array
    {
        return [
            'email_verified_at' => 'datetime',
            'password' => 'hashed',
            'account_type' => AccountType::class,
            'status' => UserStatus::class,
            'is_guest' => 'boolean',
            'app_authentication_secret' => 'encrypted',
            'app_authentication_recovery_codes' => 'encrypted:array',
            'last_login_at' => 'datetime',
            'suspended_at' => 'datetime',
        ];
    }

    /**
     * Emails are compared case-insensitively (a unique index on lower(email) backs this).
     *
     * @return Attribute<string, string>
     */
    protected function email(): Attribute
    {
        return Attribute::make(set: fn (string $value) => Str::lower(trim($value)));
    }

    /** @return BelongsTo<Vendor, $this> */
    public function vendor(): BelongsTo
    {
        return $this->belongsTo(Vendor::class);
    }

    /** @return HasOne<CustomerProfile, $this> */
    public function customerProfile(): HasOne
    {
        return $this->hasOne(CustomerProfile::class);
    }

    public function isStaff(): bool
    {
        return $this->account_type === AccountType::Staff;
    }

    public function isVendor(): bool
    {
        return $this->account_type === AccountType::Vendor;
    }

    public function isCustomer(): bool
    {
        return $this->account_type === AccountType::Customer;
    }

    public function isActive(): bool
    {
        return $this->status === UserStatus::Active;
    }

    public function isSuperAdmin(): bool
    {
        return $this->isStaff() && $this->isActive() && $this->hasRole(Roles::SUPER_ADMIN);
    }

    /**
     * The vendor's status, read in the system context: Filament checks panel access before signing the user in,
     * when the request has no user context yet, and suspension must take effect on the next request.
     */
    public function vendorStatus(): ?VendorStatus
    {
        if ($this->vendor_id === null) {
            return null;
        }

        return $this->resolvedVendorStatus ??= app(DatabaseContext::class)->asSystem(
            fn () => Vendor::query()->whereKey($this->vendor_id)->first(['id', 'status'])?->status,
        );
    }

    public function canAccessPanel(Panel $panel): bool
    {
        if (! $this->isActive()) {
            return false;
        }

        return match ($panel->getId()) {
            'admin' => $this->isStaff(),
            // Vendors that are not yet approved still sign in, to see their application status (AC-05).
            'vendor' => $this->isVendor() && ! in_array($this->vendorStatus(), [null, VendorStatus::Suspended], true),
            default => false,
        };
    }

    /**
     * Password reset links lead to the right place: staff to the admin panel, vendors to the vendor panel and
     * customers to the website.
     */
    public function sendPasswordResetNotification(#[SensitiveParameter] $token): void
    {
        $panel = match ($this->account_type) {
            AccountType::Staff => 'admin',
            AccountType::Vendor => 'vendor',
            AccountType::Customer => null,
        };

        if ($panel === null) {
            $this->notify(new StorefrontResetPassword($token));

            return;
        }

        $notification = new PanelResetPassword($token);
        $notification->url = Filament::getPanel($panel)?->getResetPasswordUrl($token, $this)
            ?? throw new LogicException("The {$panel} panel has no password reset page.");
        $this->notify($notification);
    }

    public function getAppAuthenticationSecret(): ?string
    {
        return $this->app_authentication_secret;
    }

    public function saveAppAuthenticationSecret(#[SensitiveParameter] ?string $secret): void
    {
        $this->app_authentication_secret = $secret;
        $this->saveCredentialsAsSystem();
    }

    public function getAppAuthenticationHolderName(): string
    {
        return $this->email;
    }

    /** @return ?array<string> */
    public function getAppAuthenticationRecoveryCodes(): ?array
    {
        return $this->app_authentication_recovery_codes;
    }

    /** @param  ?array<string>  $codes */
    public function saveAppAuthenticationRecoveryCodes(#[SensitiveParameter] ?array $codes): void
    {
        $this->app_authentication_recovery_codes = $codes;
        $this->saveCredentialsAsSystem();
    }

    /**
     * Two-factor data is also saved while signing in (a used recovery code is removed before the user is signed in),
     * so it is written in the system context. Filament has already verified the password at that point.
     */
    private function saveCredentialsAsSystem(): void
    {
        app(DatabaseContext::class)->asSystem(fn () => $this->save());
    }
}
