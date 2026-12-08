<?php

use App\Enums\DbActor;
use App\Enums\OfferStatus;
use App\Enums\OtpPurpose;
use App\Enums\QuotationStatus;
use App\Enums\VendorRequestStatus;
use App\Models\EmailOtp;
use App\Models\Quotation;
use App\Models\QuotationItem;
use App\Models\User;
use App\Notifications\QuotationReminder;
use App\Support\Database\DatabaseContext;
use App\Support\Database\Dialect;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Support\Facades\Notification;

uses(RefreshDatabase::class);

// These flows upload files and publish them, which requires the ClamAV/OCR pipeline in the container image.
// Shared hosting has no such pipeline: images are held for staff review instead (UPLOAD_MODERATION_PROFILE=shared),
// so the auto-clean path asserted here cannot occur there. Skipped rather than weakened.
beforeEach(function (): void {
    if (! Dialect::hasModerationTooling()) {
        $this->markTestSkipped('Requires the container moderation pipeline (ClamAV, Tesseract, zbar).');
    }
});

it('hides unverified quotations and their lines from staff and customers at the database layer', function () {
    $customer = User::factory()->create();
    $staff = User::factory()->staff()->create();
    $pending = Quotation::factory()->pendingVerification()->create(['customer_id' => $customer->id]);
    $line = $pending->items()->create(['customer_id' => $customer->id, 'product_name' => 'Unverified line', 'quantity' => 1, 'unit' => 'pieces']);
    $context = app(DatabaseContext::class);

    foreach ([DbActor::Staff->value => $staff, DbActor::Customer->value => $customer] as $actor => $account) {
        $context->set(DbActor::from($actor), $account->id);
        expect(Quotation::query()->find($pending->id))->toBeNull()
            ->and(QuotationItem::query()->find($line->id))->toBeNull();
    }
    $context->set(DbActor::System);
    expect(Quotation::query()->find($pending->id))->not->toBeNull();
});

it('removes unverified requests and linked codes after a day and clears older IP hashes', function () {
    $old = Quotation::factory()->pendingVerification()->create(['created_at' => now()->subHours(25)]);
    $recent = Quotation::factory()->pendingVerification()->create(['created_at' => now()->subHours(23)]);
    $verified = Quotation::factory()->create(['created_at' => now()->subDays(91), 'ip_hash' => str_repeat('a', 64)]);
    $fresh = Quotation::factory()->create(['created_at' => now()->subDays(89), 'ip_hash' => str_repeat('b', 64)]);

    $otp = fn (Quotation $quotation) => EmailOtp::query()->create([
        'email' => $quotation->contact_email,
        'subject_type' => $quotation->getMorphClass(),
        'subject_id' => $quotation->id,
        'purpose' => OtpPurpose::QuotationVerification,
        'code_hash' => str_repeat('c', 64),
        'expires_at' => $quotation->created_at->copy()->addMinutes(10),
        'last_sent_at' => $quotation->created_at,
        'ip_hash' => str_repeat('d', 64),
    ]);
    $expiredCode = $otp($old);
    $oldHash = $otp($verified);
    $recentHash = $otp($fresh);

    $this->artisan('quotation:maintenance', ['task' => 'retention'])->assertSuccessful();

    expect($old->fresh())->toBeNull()->and($expiredCode->fresh())->toBeNull()
        ->and($recent->fresh())->not->toBeNull()->and($verified->fresh()->ip_hash)->toBeNull()
        ->and($oldHash->fresh()->ip_hash)->toBeNull()->and($recentHash->fresh()->ip_hash)->not->toBeNull()
        ->and($fresh->fresh()->ip_hash)->not->toBeNull();
});

it('reminds an owner and supplier once then marks late responses overdue without closing the quotation', function () {
    Notification::fake();
    $owner = User::factory()->staff()->create();
    $supplier = User::factory()->vendor()->create();
    $quotation = Quotation::factory()->create(['owner_id' => $owner->id, 'status' => QuotationStatus::AssignedToVendor]);
    $brief = $quotation->vendorRequests()->create([
        'vendor_id' => $supplier->vendor_id,
        'quotation_code' => $quotation->code,
        'brief' => 'Please quote standard packaging.',
        'respond_by' => now()->addHours(10),
        'assigned_at' => now(),
    ]);
    $followUp = $quotation->followUps()->create(['owner_id' => $owner->id, 'due_at' => now()->subMinute()]);

    for ($run = 0; $run < 2; $run++) {
        $this->artisan('quotation:maintenance', ['task' => 'deadlines'])->assertSuccessful();
        $this->artisan('quotation:maintenance', ['task' => 'follow-ups'])->assertSuccessful();
    }
    Notification::assertSentToTimes($supplier, QuotationReminder::class, 1);
    Notification::assertSentToTimes($owner, QuotationReminder::class, 1);
    expect($followUp->fresh()->notified_at)->not->toBeNull()->and($brief->fresh()->reminded_at)->not->toBeNull();

    $this->travel(11)->hours();
    $this->artisan('quotation:maintenance', ['task' => 'deadlines'])->assertSuccessful();
    $this->artisan('quotation:maintenance', ['task' => 'deadlines'])->assertSuccessful();
    Notification::assertSentToTimes($supplier, QuotationReminder::class, 2);
    Notification::assertSentToTimes($owner, QuotationReminder::class, 2);
    expect($brief->fresh()->status)->toBe(VendorRequestStatus::Overdue)
        ->and($quotation->fresh()->status)->toBe(QuotationStatus::AssignedToVendor);
});

it('reminds the buyer once and expires an offer after its valid-through date', function () {
    Notification::fake();
    $quotation = Quotation::factory()->create(['status' => QuotationStatus::QuoteSent]);
    $offer = $quotation->offers()->make([
        'customer_id' => $quotation->customer_id,
        'revision' => 1,
        'number' => $quotation->code.'-R1',
        'valid_until' => today()->addDays(2),
    ]);
    $offer->forceFill(['status' => OfferStatus::Sent, 'sent_at' => now()])->save();

    $this->artisan('quotation:maintenance', ['task' => 'offers'])->assertSuccessful();
    $this->artisan('quotation:maintenance', ['task' => 'offers'])->assertSuccessful();
    Notification::assertSentToTimes($quotation->customer, QuotationReminder::class, 1);
    expect($offer->fresh()->expiry_reminded_at)->not->toBeNull()->and($offer->fresh()->status)->toBe(OfferStatus::Sent);

    $this->travel(3)->days();
    $this->artisan('quotation:maintenance', ['task' => 'offers'])->assertSuccessful();
    $this->artisan('quotation:maintenance', ['task' => 'offers'])->assertSuccessful();
    Notification::assertSentToTimes($quotation->customer, QuotationReminder::class, 2);
    expect($offer->fresh()->status)->toBe(OfferStatus::Expired)
        ->and($quotation->fresh()->status)->toBe(QuotationStatus::Expired)
        ->and($quotation->statusHistory()->sole()->to_status)->toBe(QuotationStatus::Expired);
});
