<?php

namespace App\Http\Controllers\Storefront;

use App\Domain\Quotations\GuestTracking;
use App\Domain\Quotations\WorkspaceOperations;
use App\Enums\ModerationStatus;
use App\Models\Quotation;
use App\Models\QuotationMessage;
use App\Models\User;
use App\Support\Database\DatabaseContext;
use Illuminate\Http\RedirectResponse;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\DB;

final class GuestQuotationMessageController
{
    public function store(
        Request $request,
        GuestTracking $tracking,
        WorkspaceOperations $workspace,
        DatabaseContext $context,
    ): RedirectResponse {
        $grant = $request->session()->get(GuestTracking::SESSION_GRANT);
        abort_unless(is_int($grant), 404);
        $viewer = $request->user();
        $viewer = $viewer instanceof User ? $viewer : null;
        $candidate = $tracking->quotation($grant, $viewer);
        abort_unless($candidate instanceof Quotation, 404);
        $data = $request->validate(['body' => ['required', 'string', 'max:6000']]);

        $message = $context->asSystem(fn (): QuotationMessage => DB::transaction(function () use ($candidate, $grant, $viewer, $data, $tracking, $workspace): QuotationMessage {
            Quotation::query()->whereKey($candidate->id)->lockForUpdate()->firstOrFail();
            $quotation = $tracking->quotation($grant, $viewer, lock: true);
            abort_unless($quotation instanceof Quotation && $quotation->id === $candidate->id && $quotation->customer instanceof User, 404);

            return $workspace->receiveFromCustomer($quotation->customer, $quotation, $data['body']);
        }));

        return to_route('storefront.quote.track')->withFragment('messages')
            ->with('quotation_message_status', $message->moderation_status === ModerationStatus::Flagged
                ? 'Your message is under review.'
                : 'Your message has been sent to the marketplace team.');
    }
}
