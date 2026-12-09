<?php

namespace App\Http\Controllers\Storefront;

use App\Domain\Quotations\WorkspaceOperations;
use App\Enums\ModerationStatus;
use App\Models\Quotation;
use App\Models\User;
use Illuminate\Http\RedirectResponse;
use Illuminate\Http\Request;

final class CustomerQuotationMessageController
{
    public function store(Request $request, string $code, WorkspaceOperations $workspace): RedirectResponse
    {
        $actor = $request->user();
        abort_unless($actor instanceof User && $actor->isCustomer() && $actor->isActive(), 403);
        $quotation = Quotation::query()->where('customer_id', $actor->id)->where('code', $code)->firstOrFail();
        $data = $request->validate(['body' => ['required', 'string', 'max:6000']]);
        $message = $workspace->receiveFromCustomer($actor, $quotation, $data['body']);

        return to_route('storefront.quotations.show', ['code' => $code])->withFragment('messages')
            ->with('quotation_message_status', $message->moderation_status === ModerationStatus::Flagged
                ? 'Your message is under review.'
                : 'Your message has been sent to the marketplace team.');
    }
}
