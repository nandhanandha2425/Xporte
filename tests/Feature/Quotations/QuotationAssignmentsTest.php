<?php

use App\Domain\Quotations\QuotationAssignments;
use App\Enums\DbActor;
use App\Enums\QuotationStatus;
use App\Enums\VendorRequestStatus;
use App\Enums\VendorStatus;
use App\Models\Quotation;
use App\Models\QuotationResponse;
use App\Models\User;
use App\Models\Vendor;
use App\Models\VendorQuotationBrief;
use App\Support\Database\DatabaseContext;
use App\Support\Database\Dialect;
use Illuminate\Database\Eloquent\ModelNotFoundException;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Support\Str;
use Illuminate\Validation\ValidationException;
use Symfony\Component\HttpKernel\Exception\ConflictHttpException;

uses(RefreshDatabase::class);

// These flows upload files and publish them, which requires the ClamAV/OCR pipeline in the container image.
// Shared hosting has no such pipeline: images are held for staff review instead (UPLOAD_MODERATION_PROFILE=shared),
// so the auto-clean path asserted here cannot occur there. Skipped rather than weakened.
beforeEach(function (): void {
    if (! Dialect::hasModerationTooling()) {
        $this->markTestSkipped('Requires the container moderation pipeline (ClamAV, Tesseract, zbar).');
    }
});

function assignableQuotation(array $attributes = []): Quotation
{
    $quotation = Quotation::factory()->create([
        'status' => QuotationStatus::UnderReview,
        'contact_name' => 'Sam Buyer',
        'contact_company' => 'Buyer Industries',
        'contact_email' => 'sam.buyer@example.com',
        'contact_phone' => '9990011223',
        'target_budget' => '900.00',
        'requirements' => 'Raw customer specifications',
        ...$attributes,
    ]);
    $quotation->items()->create([
        'customer_id' => $quotation->customer_id,
        'product_name' => 'Stainless steel trays',
        'variant_notes' => 'Unreviewed notes with sam.buyer@example.com',
        'quantity' => 100,
        'unit' => 'pieces',
    ]);

    return $quotation;
}

it('shares only a redacted snapshot with each approved supplier', function () {
    $quotation = assignableQuotation();
    $staff = User::factory()->staff()->create();
    [$first, $second] = Vendor::factory()->count(2)->create()->all();
    $assignments = app(QuotationAssignments::class);
    $brief = "Quote a brushed finish for Sam Buyer at Buyer Industries.\nEmail sam dot buyer at example dot com.\nUse protective packaging.";
    $preview = $assignments->previewBrief($quotation, $brief);
    $requests = $assignments->assign($staff, $quotation, [$first->id, $second->id], $brief, now()->addHours(3));

    expect($quotation->fresh()->status)->toBe(QuotationStatus::AssignedToVendor)
        ->and($preview)->toContain('brushed finish', 'Use protective packaging.')
        ->not->toContain('Sam Buyer', 'Buyer Industries', 'example')
        ->and($requests[0]->brief)->toBe($preview)
        ->and($requests[0]->shared_budget)->toBeNull()
        ->and($requests[0]->items()->sole()->variant_notes)->toBeNull();

    app(DatabaseContext::class)->set(DbActor::Vendor, null, $first->id);
    $record = VendorQuotationBrief::query()->sole();
    expect($record->id)->toBe($requests[0]->id)
        ->and($record->getAttributes())->not->toHaveKeys(['contact_email', 'customer_id', 'delivery_pincode'])
        ->and($record->items()->sole()->product_name)->toBe('Stainless steel trays')
        ->and(Quotation::query()->count())->toBe(0);
});

it('keeps parallel requests open and prevents repeating responses or changing a used request key', function () {
    $quotation = assignableQuotation();
    $staff = User::factory()->staff()->create();
    [$first, $second, $third] = User::factory()->vendor()->count(3)->create()->all();
    $assignments = app(QuotationAssignments::class);
    $firstRequests = $assignments->assign($staff, $quotation, [$first->vendor_id, $second->vendor_id], 'Quote the standard finish.', now()->addHours(2));
    [$firstRequest, $secondRequest] = $firstRequests;

    $payload = [
        'valid_until' => today()->addDays(2)->toDateString(),
        'lines' => [['request_item_id' => $firstRequest->items()->sole()->id, 'unit_price' => '29.75']],
    ];
    $key = (string) Str::uuid();
    $response = $assignments->respond($first, $firstRequest->id, $payload, $key);
    expect($assignments->respond($first, $firstRequest->id, $payload, $key)->id)->toBe($response->id)
        ->and($response->lines()->sole()->unit_price)->toBe('29.75')
        ->and($secondRequest->fresh()->status)->toBe(VendorRequestStatus::Pending)
        ->and($quotation->fresh()->status)->toBe(QuotationStatus::VendorResponded);
    expect(fn () => $assignments->respond($first, $firstRequest->id, [...$payload, 'moq' => 25], $key))
        ->toThrow(ConflictHttpException::class);
    expect(fn () => $assignments->respond($second, $firstRequest->id, $payload, $key))
        ->toThrow(ModelNotFoundException::class);

    $thirdRequest = $assignments->assign($staff, $quotation->fresh(), [$third->vendor_id], 'Quote the standard finish.', now()->addHours(6))[0];
    $assignments->decline($third, $thirdRequest->id, 'Unable to produce in this period.');
    $this->travel(3)->hours();
    expect($assignments->counts($quotation))->toBe(['assigned' => 3, 'responded' => 1, 'pending' => 0, 'overdue' => 1, 'declined' => 1, 'withdrawn' => 0]);

    $lateResponse = $assignments->respond($staff, $secondRequest->id, [
        'valid_until' => today()->addDays(2)->toDateString(),
        'lines' => [['request_item_id' => $secondRequest->items()->sole()->id, 'unit_price' => '123.19']],
    ], (string) Str::uuid());
    expect($lateResponse->is_late)->toBeTrue()
        ->and($lateResponse->entered_by_admin)->toBeTrue()
        ->and($assignments->counts($quotation))->toBe(['assigned' => 3, 'responded' => 2, 'pending' => 0, 'overdue' => 0, 'declined' => 1, 'withdrawn' => 0]);

    app(DatabaseContext::class)->set(DbActor::Vendor, $first->id, $first->vendor_id);
    expect(QuotationResponse::query()->pluck('id')->all())->toBe([$response->id]);
});

it('rejects ineligible suppliers and refuses a response priced against another request item', function () {
    $assignments = app(QuotationAssignments::class);
    $quotation = assignableQuotation();
    $staff = User::factory()->staff()->create();
    [$first, $second] = User::factory()->vendor()->count(2)->create()->all();
    $suspended = Vendor::factory()->status(VendorStatus::Suspended)->create();

    expect(fn () => $assignments->assign($staff, $quotation, [$first->vendor_id, $suspended->id], 'Quote stainless trays.', now()->addHours(5)))
        ->toThrow(ValidationException::class);
    expect($quotation->vendorRequests()->count())->toBe(0);

    [$firstRequest, $secondRequest] = $assignments->assign($staff, $quotation, [$first->vendor_id, $second->vendor_id], 'Quote stainless trays.', now()->addHours(5));
    expect(fn () => $assignments->respond($first, $firstRequest->id, [
        'valid_until' => today()->addDay()->toDateString(),
        'lines' => [['request_item_id' => $secondRequest->items()->sole()->id, 'unit_price' => '9.99']],
    ], (string) Str::uuid()))->toThrow(ValidationException::class);

    expect($firstRequest->fresh()->status)->toBe(VendorRequestStatus::Pending)
        ->and(QuotationResponse::query()->count())->toBe(0);
});

it('renders the workspace and gives each vendor access to its own prices only', function () {
    $assignments = app(QuotationAssignments::class);
    $quotation = assignableQuotation();
    $staff = User::factory()->staff()->create();
    [$first, $second] = User::factory()->vendor()->count(2)->create()->all();
    [$firstRequest, $secondRequest] = $assignments->assign($staff, $quotation, [$first->vendor_id, $second->vendor_id], 'Quote stainless trays.', now()->addHours(5));
    foreach ([[$first, $firstRequest, '29.75'], [$second, $secondRequest, '123.19']] as [$vendor, $request, $price]) {
        $assignments->respond($vendor, $request->id, [
            'valid_until' => today()->addDays(2)->toDateString(),
            'lines' => [['request_item_id' => $request->items()->sole()->id, 'unit_price' => $price]],
        ], (string) Str::uuid());
    }

    $this->actingAs($staff)->get(route('filament.admin.resources.quotations.view', $quotation))
        ->assertOk()->assertSee('Assigned')->assertSee('Declined')->assertSee('29.75')->assertSee('123.19');
    $this->actingAs($first)->get(route('filament.vendor.resources.quotation-briefs.index'))
        ->assertOk()->assertSee($quotation->code);
    $this->get(route('filament.vendor.resources.quotation-briefs.view', $firstRequest->id))
        ->assertOk()->assertSee('29.75')->assertDontSee('123.19')->assertDontSee('sam.buyer@example.com');
    $this->get(route('filament.vendor.resources.quotation-briefs.view', $secondRequest->id))->assertNotFound();
});
