<?php

namespace App\Support\Database;

use Illuminate\Support\Facades\DB;
use RuntimeException;

/**
 * Cross-process mutual exclusion for work that must not run concurrently.
 *
 * On PostgreSQL this is `pg_advisory_xact_lock`, which is tied to the transaction: it is released when the
 * transaction ends, including on rollback, so callers only have to hold a transaction.
 *
 * MySQL has no transaction-scoped advisory lock. `GET_LOCK` belongs to the session, so it must be released
 * explicitly, and it is not undone by a rollback. This class gives both drivers the same contract for the four call
 * sites that need it (quotation idempotency, OTP sends, staff role changes): acquire while a transaction is open,
 * and release as soon as it ends either way.
 */
final class LockManager
{
    /** @var array<string, int> MySQL lock name => acquisition depth for this process. */
    private array $held = [];

    /** Acquire the lock for $resource. The caller must already hold a database transaction. */
    public function acquire(string $resource): void
    {
        if (Dialect::isPgsql()) {
            DB::selectOne('select pg_advisory_xact_lock(hashtextextended(?, 0))', [$resource]);

            return;
        }

        $name = $this->name($resource);

        if (($this->held[$name] ?? 0) === 0) {
            $result = DB::selectOne('select get_lock(?, 30) as acquired', [$name]);

            if ((int) ($result->acquired ?? 0) !== 1) {
                throw new RuntimeException('Could not acquire the '.$resource.' lock within 30 seconds.');
            }
        }

        $this->held[$name] = ($this->held[$name] ?? 0) + 1;

        // A session lock survives both commit and rollback, so release it when the transaction settles rather than
        // leaving it attached to a pooled connection that the next request will reuse.
        // Release when the transaction settles, whichever way it ends. Outside a transaction `afterCommit` runs the
        // callback immediately, so the lock is never left held on a connection the next request will reuse.
        DB::connection()->afterCommit(fn () => $this->release($name));
    }

    /** Release every MySQL session lock this process still holds (request termination, test teardown). */
    public function releaseAll(): void
    {
        foreach (array_keys($this->held) as $name) {
            $this->release($name);
        }
    }

    private function release(string $name): void
    {
        $depth = ($this->held[$name] ?? 0) - 1;

        if ($depth > 0) {
            $this->held[$name] = $depth;

            return;
        }

        unset($this->held[$name]);

        if (Dialect::isPgsql()) {
            return;
        }

        try {
            DB::selectOne('select release_lock(?) as released', [$name]);
        } catch (\Throwable) {
            // The connection may already be closed; MySQL drops its session locks with it.
        }
    }

    /**
     * MySQL caps user-level lock names at 64 characters (error 4163). The prefix is counted in that budget, so a
     * long resource is hashed down to fit rather than appended after the hash.
     */
    private function name(string $resource): string
    {
        $prefix = 'marketplace:';

        if (strlen($prefix.$resource) <= 64) {
            return $prefix.$resource;
        }

        return 'mp:'.substr(hash('sha256', $resource), 0, 60);
    }
}
