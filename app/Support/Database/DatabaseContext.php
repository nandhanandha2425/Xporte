<?php

namespace App\Support\Database;

use App\Enums\AccountType;
use App\Enums\DbActor;
use App\Enums\UserStatus;
use App\Enums\VendorStatus;
use App\Models\User;
use Illuminate\Contracts\Auth\Authenticatable;
use Illuminate\Database\Connection;
use Illuminate\Database\DatabaseManager;

/**
 * Who the current database session acts for: the app.actor, app.user_id and app.vendor_id settings that the
 * row-level security policies read (docs/plan.md v2.1 #7, App\Support\Database\RowLevelSecurity).
 *
 * The values are session-level (`set_config(..., false)`) and are re-applied whenever the application connection is
 * (re)established or a transaction rolls back, so the database always matches the state held here.
 *
 * - Console commands, the scheduler, queue workers and tests start as `system`.
 * - HTTP requests start with no context (nothing visible); SetDatabaseContext sets it from the signed-in user and
 *   restores the previous context when the request ends.
 * - Each queued job runs as `system` and restores the previous context afterwards, so a job run synchronously inside
 *   a request cannot leave the request with more privileges.
 */
final class DatabaseContext
{
    private ?DbActor $actor;

    private ?int $userId = null;

    private ?int $vendorId = null;

    /** @var array{0: ?DbActor, 1: ?int, 2: ?int}|null */
    private ?array $requestSnapshot = null;

    /** @var array<int, array{0: ?DbActor, 1: ?int, 2: ?int}> */
    private array $jobSnapshots = [];

    public function __construct(
        private readonly DatabaseManager $db,
        private readonly string $connectionName,
        ?DbActor $initialActor,
    ) {
        $this->actor = $initialActor;
    }

    public function actor(): ?DbActor
    {
        return $this->actor;
    }

    public function userId(): ?int
    {
        return $this->userId;
    }

    public function vendorId(): ?int
    {
        return $this->vendorId;
    }

    public function handles(string $connectionName): bool
    {
        return in_array($connectionName, [$this->connectionName, 'migrate'], true);
    }

    public function set(?DbActor $actor, ?int $userId = null, ?int $vendorId = null): void
    {
        $this->actor = $actor;
        $this->userId = $userId;
        $this->vendorId = $actor === DbActor::Vendor ? $vendorId : null;

        // A connection that does not exist yet picks the context up when it is established.
        if (array_key_exists($this->connectionName, $this->db->getConnections())) {
            $this->applyTo($this->db->connection($this->connectionName));
        }
    }

    /** The context for a signed-in user: suspended or unknown accounts get the anonymous `public` context. */
    public function forUser(?Authenticatable $user): void
    {
        if (! $user instanceof User || $user->status !== UserStatus::Active
            || ($user->isVendor() && $user->vendorStatus() === VendorStatus::Suspended)) {
            $this->set(DbActor::Public);

            return;
        }

        match ($user->account_type) {
            AccountType::Staff => $this->set(DbActor::Staff, $user->id),
            AccountType::Vendor => $this->set(DbActor::Vendor, $user->id, $user->vendor_id),
            AccountType::Customer => $this->set(DbActor::Customer, $user->id),
        };
    }

    /**
     * Runs trusted application code that must see or change rows regardless of the current user, such as resolving
     * the signed-in user or consuming a one-time code. Callers authorise the action before calling this.
     *
     * @template TReturn
     *
     * @param  callable(): TReturn  $callback
     * @return TReturn
     */
    public function asSystem(callable $callback): mixed
    {
        $previous = $this->snapshot();
        $this->set(DbActor::System);

        try {
            return $callback();
        } finally {
            $this->restore($previous);
        }
    }

    public function beginRequest(): void
    {
        $this->requestSnapshot ??= $this->snapshot();
    }

    public function inRequest(): bool
    {
        return $this->requestSnapshot !== null;
    }

    public function endRequest(): void
    {
        if ($this->requestSnapshot !== null) {
            $this->restore($this->requestSnapshot);
            $this->requestSnapshot = null;
        }
    }

    public function beginJob(int $jobKey): void
    {
        $this->jobSnapshots[$jobKey] = $this->snapshot();
        $this->set(DbActor::System);
    }

    public function endJob(int $jobKey): void
    {
        if (array_key_exists($jobKey, $this->jobSnapshots)) {
            $this->restore($this->jobSnapshots[$jobKey]);
            unset($this->jobSnapshots[$jobKey]);
        }
    }

    /**
     * Push the current actor onto the database session so the row-level security policies can read it.
     *
     * Only PostgreSQL does this, through three session-scoped GUC settings. On MySQL there is no equivalent (user
     * variables are not visible to views or enforced by the engine), so the actor stays PHP-side state and the model
     * scopes in App\Models\Concerns\BelongsToVendor / BelongsToCustomer read it directly. Staying a no-op there keeps
     * every existing caller working on both drivers.
     */
    public function applyTo(Connection $connection): void
    {
        if (! Dialect::isPgsql($connection)) {
            return;
        }

        $connection->select(
            'select set_config(?, ?, false), set_config(?, ?, false), set_config(?, ?, false)',
            [
                'app.actor', $this->actor === null ? '' : $this->actor->value,
                'app.user_id', $this->userId === null ? '' : (string) $this->userId,
                'app.vendor_id', $this->vendorId === null ? '' : (string) $this->vendorId,
            ],
        );
    }

    /** Re-applies the context after a rollback undid settings changed inside the transaction. */
    public function reapply(string $connectionName): void
    {
        if ($this->handles($connectionName) && array_key_exists($connectionName, $this->db->getConnections())) {
            $this->applyTo($this->db->connection($connectionName));
        }
    }

    /** @return array{0: ?DbActor, 1: ?int, 2: ?int} */
    private function snapshot(): array
    {
        return [$this->actor, $this->userId, $this->vendorId];
    }

    /** @param  array{0: ?DbActor, 1: ?int, 2: ?int}  $snapshot */
    private function restore(array $snapshot): void
    {
        $this->set(...$snapshot);
    }
}
