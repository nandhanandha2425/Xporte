<?php

namespace App\Domain\Security;

use App\Enums\BlocklistKind;
use App\Models\SpamBlocklistEntry;
use App\Support\Database\DatabaseContext;
use Illuminate\Database\Eloquent\Builder;
use Illuminate\Support\Str;
use Illuminate\Validation\ValidationException;
use SensitiveParameter;

/**
 * Checks website submissions against the spam blocklist (docs/plan.md §8.3): an exact email, its domain, the hashed
 * IP address or the hashed phone number. Entries that have expired no longer match. The blocklist is staff-only
 * under row-level security, so the check runs as the system.
 */
final class Blocklist
{
    public function __construct(
        private readonly DatabaseContext $context,
        private readonly BlocklistValue $values,
    ) {}

    public function matches(
        #[SensitiveParameter] ?string $email = null,
        #[SensitiveParameter] ?string $ip = null,
        #[SensitiveParameter] ?string $phone = null,
    ): bool {
        $checks = [];
        $address = $email === null ? null : $this->normalise(BlocklistKind::Email, $email);
        if ($address !== null) {
            $checks[] = [BlocklistKind::Email, $address];
            $checks[] = [BlocklistKind::Domain, Str::after($address, '@')];
        }
        foreach ([[BlocklistKind::IpHash, $ip], [BlocklistKind::PhoneHash, $phone]] as [$kind, $value]) {
            $normalised = $value === null || trim($value) === '' ? null : $this->normalise($kind, $value);
            if ($normalised !== null) {
                $checks[] = [$kind, $normalised];
            }
        }

        if ($checks === []) {
            return false;
        }

        return (bool) $this->context->asSystem(fn (): bool => SpamBlocklistEntry::query()
            ->where(function (Builder $query) use ($checks): void {
                foreach ($checks as [$kind, $value]) {
                    $query->orWhere(fn (Builder $entry) => $entry->where('kind', $kind->value)->where('value', $value));
                }
            })
            ->where(fn (Builder $query) => $query->whereNull('expires_at')->orWhere('expires_at', '>', now()))
            ->exists());
    }

    /** The stored form of a value, or null when it is not a valid value of that kind. */
    private function normalise(BlocklistKind $kind, #[SensitiveParameter] string $value): ?string
    {
        try {
            return $this->values->normalise($kind, $value);
        } catch (ValidationException) {
            return null;
        }
    }
}
