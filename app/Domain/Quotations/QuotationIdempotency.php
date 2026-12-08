<?php

namespace App\Domain\Quotations;

use App\Models\IdempotencyKey;
use App\Support\Database\DatabaseContext;
use App\Support\Database\LockManager;
use Closure;
use Illuminate\Support\Facades\DB;
use Symfony\Component\HttpKernel\Exception\ConflictHttpException;

/** Serializes retries and stores the result in the same transaction as the operation. */
final class QuotationIdempotency
{
    public function __construct(
        private readonly DatabaseContext $context,
        private readonly LockManager $locks,
    ) {}

    /**
     * @param  Closure(): array<string, int|string|bool|null>  $operation
     * @return array<string, int|string|bool|null>
     */
    public function run(string $scope, string $action, string $key, string $hash, Closure $operation): array
    {
        return $this->context->asSystem(fn () => DB::transaction(function () use ($scope, $action, $key, $hash, $operation): array {
            $this->lock('quotation-idempotency:'.hash('sha256', $scope.'|'.$action.'|'.$key));
            $entry = IdempotencyKey::query()->where(compact('scope', 'action', 'key'))->first();
            if ($entry !== null && $entry->expires_at->isFuture()) {
                if (! hash_equals($entry->request_hash, $hash) || $entry->result === null) {
                    throw new ConflictHttpException('This request ID was already used. Start a new request to submit changes.');
                }

                return $entry->result;
            }

            $result = $operation();

            IdempotencyKey::query()->updateOrCreate(compact('scope', 'action', 'key'), [
                'request_hash' => $hash,
                'status' => 'completed',
                'result' => $result,
                'expires_at' => now()->addDay(),
            ]);

            return $result;
        }));
    }

    /** The caller must already hold a database transaction. */
    public function lock(string $resource): void
    {
        $this->locks->acquire($resource);
    }
}
