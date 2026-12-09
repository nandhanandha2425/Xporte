<?php

use App\Domain\Quotations\QuotationAssignments;
use App\Domain\Quotations\WorkspaceOperations;
use App\Enums\DbActor;
use App\Enums\FollowUpChannel;
use App\Enums\MessageChannel;
use App\Enums\ModerationStatus;
use App\Enums\QuotationStatus;
use App\Models\InternalNote;
use App\Models\Quotation;
use App\Models\QuotationFollowUp;
use App\Models\QuotationMessage;
use App\Models\User;
use App\Models\Vendor;
use App\Notifications\QuotationReminder;
use App\Support\Database\DatabaseContext;
use App\Support\Database\Dialect;
use Illuminate\Auth\Access\AuthorizationException;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Support\Facades\Notification;
use Illuminate\Validation\ValidationException;

uses(RefreshDatabase::class);

// These flows upload files and publish them, which requires the ClamAV/OCR pipeline in the container image.
// Shared hosting has no such pipeline: images are held for staff review instead (UPLOAD_MODERATION_PROFILE=shared),
// so the auto-clean path asserted here cannot occur there. Skipped rather than weakened.
beforeEach(function (): void {
    if (! Dialect::hasModerationTooling()) {
        $this->markTestSkipped('Requires the container moderation pipeline (ClamAV, Tesseract, zbar).');
    }
});

it('keeps separate conversations and relays a redacted staff copy of a reviewed message', function () {
    Notification::fake();
    $workspace = app(WorkspaceOperations::class);
    $admin = User::factory()->staff()->create();
    $customer = User::factory()->create();
    $vendor = Vendor::factory()->create(['address_line1' => '42 Private Factory Road']);
    $supplierUser = User::factory()->vendor($vendor)->create();
    $quote = Quotation::factory()->create([
        'customer_id' => $customer->id,
        'status' => QuotationStatus::UnderReview,
        'contact_name' => 'Private Buyer',
        'owner_id' => $admin->id,
    ]);
    $quote->items()->create(['customer_id' => $customer->id, 'product_name' => 'Steel boxes', 'quantity' => 50, 'unit' => 'pieces']);
    [$request] = app(QuotationAssignments::class)->assign($admin, $quote, [$vendor->id], 'Quote steel boxes.', now()->addDays(2));

    $flagged = $workspace->receiveFromVendor($supplierUser, $request->id, 'Find me at sales at example dot com.');
    $reviewed = $workspace->receiveFromVendor($supplierUser, $request->id, 'Production takes ten working days.');
    $customerReply = $workspace->receiveFromCustomer($customer, $quote, 'Can the boxes be shipped in one pallet?');

    expect($flagged->moderation_status)->toBe(ModerationStatus::Flagged)
        ->and($flagged->sent_at)->toBeNull()
        ->and($reviewed->moderation_status)->toBe(ModerationStatus::Clean)
        ->and($customerReply->channel)->toBe(MessageChannel::Customer);
    expect(fn () => $workspace->send($admin, $quote, MessageChannel::Customer, 'Forward this.', relayFromId: $flagged->id))
        ->toThrow(ValidationException::class);
    expect(fn () => $workspace->send($supplierUser, $quote, MessageChannel::Customer, 'Direct message.'))
        ->toThrow(AuthorizationException::class);

    $copy = $workspace->send($admin, $quote, MessageChannel::Customer,
        "Production takes ten working days.\nFactory: 42 Private Factory Road.\nPrivate Buyer may approve the option.",
        relayFromId: $reviewed->id);
    expect($copy->sender_role)->toBe('staff')
        ->and($copy->relayed_from_id)->toBe($reviewed->id)
        ->and($copy->body)->toContain('Production takes ten working days.')
        ->not->toContain('Private Factory Road', 'Private Buyer');

    Notification::assertSentTo($customer, QuotationReminder::class);
    app(DatabaseContext::class)->set(DbActor::Customer, $customer->id);
    expect(QuotationMessage::query()->orderBy('id')->pluck('id')->all())->toBe([$customerReply->id, $copy->id]);
    app(DatabaseContext::class)->set(DbActor::Vendor, $supplierUser->id, $vendor->id);
    expect(QuotationMessage::query()->orderBy('id')->pluck('id')->all())->toBe([$flagged->id, $reviewed->id]);
});

it('tracks the next incomplete follow-up and keeps internal notes private', function () {
    $workspace = app(WorkspaceOperations::class);
    $admin = User::factory()->staff()->create();
    $customer = User::factory()->create();
    $quote = Quotation::factory()->create(['customer_id' => $customer->id]);
    $later = $workspace->schedule($admin, $quote, $admin->id, now()->addDays(4), FollowUpChannel::Call);
    $earlier = $workspace->schedule($admin, $quote, $admin->id, now()->addDays(2), FollowUpChannel::Email, 'Check sourcing availability.');
    expect($quote->fresh()->next_follow_up_at->equalTo($earlier->due_at))->toBeTrue();

    $workspace->complete($admin, $quote, $earlier->id, 'Awaiting revised requirements.');
    expect($quote->fresh()->next_follow_up_at->equalTo($later->due_at))->toBeTrue();
    expect(fn () => $workspace->complete($admin, $quote, $earlier->id, 'Repeated update.'))
        ->toThrow(ValidationException::class);
    $workspace->addNote($admin, $quote, 'Staff-only planning note.', true);

    app(DatabaseContext::class)->set(DbActor::Customer, $customer->id);
    expect(InternalNote::query()->count())->toBe(0)
        ->and(QuotationFollowUp::query()->count())->toBe(0);
});
