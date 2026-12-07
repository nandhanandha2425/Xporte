<?php

namespace App\Domain\Quotations;

use App\Enums\BlocklistKind;
use App\Enums\QuotationStatus;
use App\Models\Quotation;
use App\Models\SpamBlocklistEntry;
use App\Models\User;
use App\Support\Database\DatabaseContext;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Gate;
use Symfony\Component\HttpKernel\Exception\ConflictHttpException;

final class QuotationSpamReview
{
    public function __construct(private readonly DatabaseContext $context) {}

    public function mark(User $reviewer, Quotation $quotation, string $reason): void
    {
        Gate::forUser($reviewer)->authorize('markSpam', $quotation);

        $this->context->asSystem(fn () => DB::transaction(function () use ($reviewer, $quotation, $reason): void {
            $locked = Quotation::query()->whereKey($quotation->id)->lockForUpdate()->firstOrFail();
            Gate::forUser(User::query()->findOrFail($reviewer->id))->authorize('markSpam', $locked);
            abort_if($locked->status === QuotationStatus::PendingVerification, 404);
            if ($locked->lock_version !== $quotation->lock_version) {
                throw new ConflictHttpException('The quotation changed. Refresh before marking it as spam.');
            }

            SpamBlocklistEntry::query()->upsert([[
                'kind' => BlocklistKind::Email->value,
                'value' => mb_strtolower(trim($locked->contact_email)),
                'reason' => $reason,
                'created_by' => $reviewer->id,
                'expires_at' => null,
            ]], ['kind', 'value'], ['reason', 'expires_at', 'updated_at']);
            $locked->forceFill(['flagged_spam' => true, 'lock_version' => $locked->lock_version + 1])->save();
            activity('quotation')->performedOn($locked)->causedBy($reviewer)->event('marked_spam')
                ->withProperty('reason', $reason)->log('Marked quotation as spam and blocked sender');
        }));
    }
}
