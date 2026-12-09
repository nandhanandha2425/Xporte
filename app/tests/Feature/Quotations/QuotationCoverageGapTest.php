<?php

use App\Auth\Permissions;
use App\Auth\Roles;
use App\Domain\Products\InventoryService;
use App\Domain\Quotations\OfferBuilder;
use App\Domain\Quotations\OfferDecisions;
use App\Domain\Quotations\OfferDelivery;
use App\Domain\Quotations\OfferingEligibility;
use App\Domain\Quotations\QuotationAssignments;
use App\Domain\Quotations\QuotationMaintenance;
use App\Domain\Quotations\QuotationSpamReview;
use App\Domain\Quotations\QuotationWorkflow;
use App\Domain\Quotations\SubmissionService;
use App\Domain\Quotations\WorkspaceOperations;
use App\Domain\Security\QuotationSpamGuard;
use App\Enums\FollowUpChannel;
use App\Enums\MessageChannel;
use App\Enums\OfferingType;
use App\Enums\OfferStatus;
use App\Enums\QuotationStatus;
use App\Enums\TaxTreatment;
use App\Enums\VendorRequestStatus;
use App\Enums\VendorStatus;
use App\Models\Product;
use App\Models\ProductInventory;
use App\Models\ProductOffering;
use App\Models\Quotation;
use App\Models\QuotationOffer;
use App\Models\QuotationVendorRequest;
use App\Models\QuotationVendorRequestItem;
use App\Models\User;
use App\Notifications\QuotationReminder;
use App\Settings\TaxSettings;
use Illuminate\Auth\Access\AuthorizationException;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Http\UploadedFile;
use Illuminate\Support\Facades\Bus;
use Illuminate\Support\Facades\Notification;
use Illuminate\Support\Facades\Storage;
use Illuminate\Support\Str;
use Illuminate\Validation\ValidationException;
use Symfony\Component\HttpKernel\Exception\ConflictHttpException;
use Symfony\Component\HttpKernel\Exception\HttpException;
use Tests\Support\SentCodes;

require_once __DIR__.'/../../Support/QuotationOfferFixtures.php';

uses(RefreshDatabase::class);

beforeEach(function (): void {
    Notification::fake();
    TaxSettings::fake([
        'registrations' => [['gstin' => '33ABCDE1234F1Z5', 'state_code' => '33', 'label' => 'Tamil Nadu']],
        'states' => ['33' => ['name' => 'Tamil Nadu', 'utgst' => false], '27' => ['name' => 'Maharashtra', 'utgst' => false]],
        'default_gst_rate' => '18', 'place_of_supply_strategy' => 'bill_to_state', 'prices_include_gst' => false,
    ]);
});

function expectQuotationField(string $field, Closure $operation, ?string $message = null): void
{
    expect($operation)->toThrow(function (ValidationException $error) use ($field, $message): void {
        expect(array_keys($error->errors()))->toContain($field);
        if ($message !== null) {
            expect($error->errors()[$field])->toContain($message);
        }
    });
}

it('uses the live listing minimum, inventory kind and lead time at submission', function (OfferingType $type, string $shortage): void {
    $product = Product::factory()->published()->create();
    $revision = $product->liveRevision()->firstOrFail();
    if ($type !== OfferingType::ReadyToShip) {
        ProductOffering::factory()->for($revision, 'revision')->create(['offering_type' => $type]);
    }
    $eligibility = app(OfferingEligibility::class);
    $submit = fn (int $quantity, int $days = 3) => $eligibility->forSubmission($product->slug, $type, $quantity, today()->addDays($days));
    if ($type === OfferingType::WhiteLabeling) {
        expect($submit(10000)['quantity'])->toBe(10000);
    } else {
        expectQuotationField('quantity', fn () => $submit(100), $shortage);
    }
    foreach (['blue', 'green'] as $variant) {
        ProductInventory::factory()->for($product)->create([
            'offering_type' => $type, 'kind' => InventoryService::kindForOffering($type),
            'variant_label' => $variant, 'quantity' => 50,
        ]);
    }
    expect($submit(100))->toBe([
        'product_id' => $product->id, 'product_revision_id' => $revision->id, 'category_id' => $revision->category_id,
        'product_name' => $revision->name, 'offering_type' => $type->value, 'quantity' => 100, 'unit' => $revision->unit, 'warning' => null,
    ])->and($submit(100, 2)['warning'])->toContain('earlier than the minimum lead time');
    expectQuotationField('quantity', fn () => $submit(99), 'This offering requires a minimum quantity of 100.');
    expectQuotationField('quantity', fn () => $submit(101), $shortage);
})->with([
    [OfferingType::ReadyToShip, 'The requested quantity exceeds available stock.'],
    [OfferingType::PreOrder, 'The requested quantity exceeds the remaining pre-order capacity.'],
    [OfferingType::WhiteLabeling, 'The requested quantity exceeds monthly production capacity.'],
]);

it('rejects unpublished products, paused offerings and suspended suppliers', function (): void {
    $service = app(OfferingEligibility::class);
    $type = OfferingType::ReadyToShip;
    $draft = Product::factory()->create();
    $product = Product::factory()->published()->create();
    expectQuotationField('product', fn () => $service->forSubmission($draft->slug, $type, 100));
    expectQuotationField('offering', fn () => $service->forSubmission($product->slug, OfferingType::PreOrder, 100));
    $product->offeringControls()->create(['vendor_id' => $product->vendor_id, 'offering_type' => $type, 'is_paused' => true]);
    expectQuotationField('offering', fn () => $service->forSubmission($product->slug, $type, 100));
    $product->vendor()->update(['status' => VendorStatus::Suspended]);
    expectQuotationField('vendor', fn () => $service->forAssignment($product->vendor_id));
    expectQuotationField('product', fn () => $service->forSubmission($product->slug, $type, 100));
});

it('validates response dates, status and minimums against the current listing', function (): void {
    $service = app(OfferingEligibility::class);
    $product = Product::factory()->published()->create();
    $request = (new QuotationVendorRequest)->forceFill(['status' => VendorRequestStatus::Overdue, 'vendor_id' => $product->vendor_id]);
    $service->forResponse($request, today(), 1);
    expectQuotationField('valid_until', fn () => $service->forResponse($request, today()->subDay()));
    expectQuotationField('moq', fn () => $service->forResponse($request, today(), 0));
    $request->status = VendorRequestStatus::Responded;
    expectQuotationField('request', fn () => $service->forResponse($request, today()));
    $item = new QuotationVendorRequestItem(['vendor_id' => $product->vendor_id, 'product_id' => $product->id, 'offering_type' => OfferingType::ReadyToShip]);
    $service->forResponseLine($item, 100, 100);
    expectQuotationField('moq', fn () => $service->forResponseLine($item, 99, 100));
    expectQuotationField('moq', fn () => $service->forResponseLine($item, null, 99));
    $item->offering_type = null;
    expectQuotationField('request', fn () => $service->forResponseLine($item, 100));
});

it('rechecks catalog quantities and minimum overrides on delivery and acceptance', function (): void {
    Storage::fake('local');
    [$quote, $source] = quotationOfferSource();
    $product = Product::factory()->published()->create(['vendor_id' => $source->vendor_id]);
    $stock = ProductInventory::factory()->for($product)->create(['quantity' => 10]);
    $source->requestItem()->update(['product_id' => $product->id, 'offering_type' => OfferingType::ReadyToShip]);
    $staff = User::factory()->staff(Roles::ADMIN)->create();
    $builder = app(OfferBuilder::class);
    $draft = $builder->saveDraft($staff, $quote, quotationOfferHeader(), [['response_line_id' => $source->id, 'moq_override_reason' => 'Approved sample order']]);
    $line = $draft->lines()->sole();
    $line->forceFill(['moq_override_reason' => null])->save();
    $eligibility = app(OfferingEligibility::class);
    $delivery = app(OfferDelivery::class);
    expect($delivery->preview($draft, $staff))->toStartWith('%PDF')
        ->and($delivery->authenticity('unknown'))->toBeNull();
    expectQuotationField('offer', fn () => $delivery->send($staff, $quote, $draft, (string) Str::uuid()), 'Explain why this line is below the applicable minimum of 100.');
    expect(Storage::disk('local')->allFiles())->toBe([])
        ->and($draft->refresh()->pdf_media_id)->toBeNull();
    $line->forceFill(['moq_override_reason' => 'Approved sample order'])->save();
    $extra = $line->replicate();
    $extra->save();
    expectQuotationField('quantity', fn () => $eligibility->forSending($draft));
    $extra->delete();
    expect($eligibility->forSending($draft))->toBe([['line_id' => $line->id, 'minimum_order' => 100, 'override_reason' => 'Approved sample order']]);
    $delivery->send($staff, $quote, $draft, (string) Str::uuid());
    expect(fn () => $delivery->send($staff, $quote, $draft, (string) Str::uuid()))->toThrow(ConflictHttpException::class);
    $draft->refresh();
    $quote->refresh();
    $stock->update(['quantity' => 9]);
    expectQuotationField('quantity', fn () => $eligibility->forAcceptance($quote, $draft));
    $stock->update(['quantity' => 10]);
    $draft->valid_until = today();
    $eligibility->forAcceptance($quote, $draft);
    $draft->valid_until = today()->subDay();
    expectQuotationField('offer', fn () => $eligibility->forAcceptance($quote, $draft));
});

it('requires a future send date and a matching current response on every offer line', function (): void {
    [$quote, $source] = quotationOfferSource();
    $staff = User::factory()->staff(Roles::ADMIN)->create();
    $draft = app(OfferBuilder::class)->saveDraft($staff, $quote, quotationOfferHeader(), [['response_line_id' => $source->id]]);
    $service = app(OfferingEligibility::class);
    $draft->valid_until = today();
    expectQuotationField('valid_until', fn () => $service->forSending($draft));
    $draft->refresh();
    $source->response()->update(['is_current' => false]);
    expectQuotationField('offer', fn () => $service->forSending($draft), 'Every line needs a current supplier response that is still valid.');
    $draft->lines()->update(['offering_type' => OfferingType::ReadyToShip]);
    expectQuotationField('offer', fn () => $service->forSending($draft), 'Every line must use a supplier response for the same quotation item and sourcing option.');
    $draft->lines()->delete();
    expectQuotationField('offer', fn () => $service->forSending($draft), 'The offer needs at least one priced line.');
});

it('checks assignments before creating requests and only extends an open deadline', function (): void {
    $quote = Quotation::factory()->create(['status' => QuotationStatus::UnderReview])->refresh();
    $product = Product::factory()->published()->create();
    $staff = User::factory()->staff()->create();
    $service = app(QuotationAssignments::class);
    $assign = fn (string $brief = 'Quote standard packaging.') => $service->assign($staff, $quote, [$product->vendor_id], $brief, now()->addDay());
    expectQuotationField('brief', fn () => $assign($quote->contact_email));
    expectQuotationField('vendor_ids', fn () => $assign(), 'Add a quotation item before assigning suppliers.');
    $item = $quote->items()->create([
        'customer_id' => $quote->customer_id, 'product_id' => $product->id, 'product_name' => 'Packaging',
        'quantity' => 100, 'unit' => 'piece',
    ]);
    expectQuotationField('vendor_ids', fn () => $assign(), 'A selected product no longer has a valid sourcing option.');
    $item->update(['offering_type' => OfferingType::ReadyToShip]);
    ProductInventory::factory()->for($product)->create();
    [$request] = $assign();
    expect(fn () => $assign())->toThrow(ConflictHttpException::class);
    $quote->refresh();
    expectQuotationField('vendor_ids', fn () => $assign(), 'A selected supplier already has a brief for this quotation.');
    $request->forceFill(['status' => VendorRequestStatus::Overdue, 'overdue_notified_at' => now()])->save();
    expectQuotationField('respond_by', fn () => $service->extendDeadline($staff, $request->id, $request->respond_by, 'More time'));
    $service->extendDeadline($staff, $request->id, now()->addDays(3), 'More time');
    expect($request->refresh()->status)->toBe(VendorRequestStatus::Pending)
        ->and($request->extended_count)->toBe(1)->and($request->overdue_notified_at)->toBeNull();
    $service->withdraw($staff, $request->id, '  Scope changed  ');
    expect($request->refresh()->withdraw_reason)->toBe('Scope changed')
        ->and($service->counts($quote)['withdrawn'])->toBe(1);
    expectQuotationField('request', fn () => $service->withdraw($staff, $request->id, 'Again'));
});

it('sorts supplier price tiers and rejects an overlap at a shared endpoint', function (): void {
    $product = Product::factory()->published()->create();
    ProductInventory::factory()->for($product)->create();
    $quote = Quotation::factory()->create(['status' => QuotationStatus::UnderReview])->refresh();
    $quote->items()->create([
        'customer_id' => $quote->customer_id, 'product_id' => $product->id, 'product_name' => 'Totes',
        'offering_type' => OfferingType::ReadyToShip, 'quantity' => 100, 'unit' => 'piece',
    ]);
    $staff = User::factory()->staff()->create();
    $service = app(QuotationAssignments::class);
    [$request] = $service->assign($staff, $quote, [$product->vendor_id], 'Quote canvas totes.', now()->addDay());
    $brief = $request->items()->sole();
    $respond = fn (int $firstMax) => $service->respond($staff, $request->id, [
        'moq' => 100, 'valid_until' => today()->toDateString(),
        'lines' => [[
            'request_item_id' => $brief->id, 'unit_price' => '9', 'price_tiers' => [
                ['min_qty' => 110, 'max_qty' => null, 'unit_price' => '7'],
                ['min_qty' => 100, 'max_qty' => $firstMax, 'unit_price' => '8'],
            ],
        ]],
    ], (string) Str::uuid());
    expectQuotationField('lines', fn () => $respond(110));
    expect($respond(109)->lines()->sole()->price_tiers)->sequence(
        fn ($tier) => $tier->toMatchArray(['min_qty' => 100, 'max_qty' => 109, 'unit_price' => '8.00']),
        fn ($tier) => $tier->toMatchArray(['min_qty' => 110, 'max_qty' => null, 'unit_price' => '7.00']),
    );
});

it('limits decisions to valid states and permits staff to record a buyer rejection', function (): void {
    [$quote, $source] = quotationOfferSource();
    $staff = User::factory()->staff()->create();
    $offer = app(OfferBuilder::class)->saveDraft($staff, $quote, quotationOfferHeader(), [['response_line_id' => $source->id]]);
    $offer->forceFill(['status' => OfferStatus::Sent, 'sent_at' => now(), 'valid_until' => today()])->save();
    $quote->forceFill(['status' => QuotationStatus::QuoteSent])->save();
    $service = app(OfferDecisions::class);
    expectQuotationField('decision', fn () => $service->record($staff, $quote, $offer, QuotationStatus::New, (string) Str::uuid()));
    expectQuotationField('offer', fn () => app(QuotationWorkflow::class)->transition($quote, QuotationStatus::Expired, offer: $offer));
    $service->record($staff, $quote, $offer, QuotationStatus::Rejected, (string) Str::uuid(), 'Buyer declined');
    expect($offer->refresh()->status)->toBe(OfferStatus::Rejected)
        ->and($quote->status)->toBe(QuotationStatus::Rejected)->and($quote->closed_at)->not->toBeNull()
        ->and($quote->close_reason)->toBeNull()->and($quote->statusHistory()->sole()->reason)->toBeNull();
});

it('requires a current rendered draft before sending', function (): void {
    [$quote, $source] = quotationOfferSource();
    $staff = User::factory()->staff()->create();
    $workflow = app(QuotationWorkflow::class);
    expect(fn () => $workflow->transition($quote, QuotationStatus::QuoteSent, $staff))->toThrow(ConflictHttpException::class);
    $offer = app(OfferBuilder::class)->saveDraft($staff, $quote, quotationOfferHeader(), [['response_line_id' => $source->id]]);
    $send = fn () => $workflow->transition($quote, QuotationStatus::QuoteSent, $staff, offer: $offer);
    expectQuotationField('offer', $send, 'Generate the quotation PDF before sending.');
    $offer->update(['valid_until' => today()]);
    expectQuotationField('offer', $send, 'Choose a future validity date before sending the offer.');
    expect($quote->refresh()->status)->toBe(QuotationStatus::VendorResponded);
});

it('requires a matching quotation version and supporting request before advancing', function (): void {
    $staff = User::factory()->staff()->create();
    $buyer = User::factory()->create();
    $quote = Quotation::factory()->create(['customer_id' => $buyer->id, 'contact_email' => $buyer->email, 'status' => QuotationStatus::UnderReview])->refresh();
    $workflow = app(QuotationWorkflow::class);
    expect(fn () => $workflow->activate($quote, $buyer))->toThrow(ConflictHttpException::class)
        ->and(fn () => $workflow->transition($quote, QuotationStatus::AssignedToVendor, $staff, expectedVersion: $quote->lock_version + 1))->toThrow(ConflictHttpException::class);
    expectQuotationField('reason', fn () => $workflow->transition($quote, QuotationStatus::Cancelled, $buyer, str_repeat('a', 501)));
    expectQuotationField('status', fn () => $workflow->transition($quote, QuotationStatus::AssignedToVendor, $staff));
    $updated = $workflow->transition($quote, QuotationStatus::Cancelled, $buyer, str_repeat('a', 500));
    expect($updated->close_reason)->toBe(str_repeat('a', 500))
        ->and(fn () => app(QuotationSpamReview::class)->mark($staff, $quote, 'Unwanted'))->toThrow(ConflictHttpException::class);
});

it('previews the base price outside tiers and hides vendor costs from staff without margin permission', function (): void {
    [$quote, $source] = quotationOfferSource();
    $quoter = User::factory()->staff(Roles::SUPPORT)->create();
    $quoter->givePermissionTo(Permissions::QUOTATIONS_BUILD_OFFER);
    $builder = app(OfferBuilder::class);
    $preview = $builder->preview($quoter, $quote, quotationOfferHeader(), [['response_line_id' => $source->id, 'quantity' => 9]], [
        ['kind' => 'shipping', 'customer_amount' => '5.00', 'vendor_cost' => '3.00'],
    ]);
    expect($preview['lines'][0]['customer_unit_price'])->toBe('22.00')
        ->and($preview['lines'][0])->not->toHaveKeys(['vendor_unit_cost', 'markup_percent', 'markup_fixed'])
        ->and($preview['charges'][0])->not->toHaveKey('vendor_cost')
        ->and($preview['totals'])->not->toHaveKeys(['total_vendor_cost', 'margin_amount']);
});

it('validates offer tax facts and amounts before persisting a draft', function (): void {
    [$quote, $source] = quotationOfferSource();
    $staff = User::factory()->staff()->create();
    $builder = app(OfferBuilder::class);
    $save = fn (array $header, array $line = []) => $builder->saveDraft($staff, $quote, [...quotationOfferHeader(), ...$header], [['response_line_id' => $source->id, ...$line]]);
    expectQuotationField('header.place_of_supply_state_code', fn () => $save(['tax_treatment' => TaxTreatment::ExportWithIgst->value, 'place_of_supply_state_code' => '33']));
    expectQuotationField('header.place_of_supply_state_code', fn () => $save(['bill_to' => ['country_code' => 'SG']]));
    expectQuotationField('header.supplier_gstin', fn () => $save(['supplier_gstin' => null]));
    expectQuotationField('offer', fn () => $save([], ['customer_unit_price' => '999999999999.99', 'override_reason' => 'Custom order']));
    $quote->forceFill(['status' => QuotationStatus::New])->save();
    expectQuotationField('offer', fn () => $save([]));
    expect($quote->offers()->count())->toBe(0);
});

it('skips maintenance for closed briefs and non-staff follow-up owners', function (): void {
    [$quote, $source] = quotationOfferSource();
    $request = $source->response()->firstOrFail()->request()->firstOrFail();
    $request->forceFill(['status' => VendorRequestStatus::Pending, 'respond_by' => now()->subHour()])->save();
    $quote->forceFill(['closed_at' => now()])->save();
    $followUp = $quote->followUps()->create(['owner_id' => $quote->customer_id, 'due_at' => now()->subHour()]);
    $maintenance = app(QuotationMaintenance::class);
    $maintenance->deadlines();
    $maintenance->followUps();
    expect($request->refresh()->status)->toBe(VendorRequestStatus::Pending)
        ->and($followUp->refresh()->notified_at)->toBeNull();
    Notification::assertNothingSent();
});

it('requires future follow-ups with an active staff owner', function (): void {
    $quote = Quotation::factory()->create();
    $staff = User::factory()->staff()->create();
    $workspace = app(WorkspaceOperations::class);
    expectQuotationField('due_at', fn () => $workspace->schedule($staff, $quote, $staff->id, now(), FollowUpChannel::Call));
    expectQuotationField('owner_id', fn () => $workspace->schedule($staff, $quote, $quote->customer_id, now()->addDay(), FollowUpChannel::Email));
    expect($quote->followUps()->count())->toBe(0);
});

it('submits a catalog request with a quarantined specification and rejects an invalid attachment', function (): void {
    Bus::fake();
    Storage::fake('quarantine');
    $buyer = User::factory()->create();
    $product = Product::factory()->published()->create();
    ProductInventory::factory()->for($product)->create();
    $scope = 'user:'.$buyer->id;
    $payload = [
        'started' => app(QuotationSpamGuard::class)->started($scope), 'product' => $product->slug,
        'quantity' => 100, 'name' => 'Buyer', 'phone' => '9000000001', 'destination' => '27',
        'expected_by' => today()->addDay()->toDateString(),
    ];
    $this->travel(3)->seconds();
    $submit = fn (?string $offering, ?UploadedFile $file) => app(SubmissionService::class)->submit($buyer, $scope, [
        ...$payload, 'key' => (string) Str::uuid(), 'offering' => $offering,
    ], null, $file);
    expectQuotationField('offering', fn () => $submit(null, null));
    $type = OfferingType::ReadyToShip->value;
    expectQuotationField('attachment', fn () => $submit($type, UploadedFile::fake()->createWithContent('invalid.pdf', 'plain text')));
    $result = $submit($type, UploadedFile::fake()->createWithContent('brief.pdf', "%PDF-1.4\n%%EOF"));
    $quote = Quotation::query()->findOrFail($result['id']);
    expect($result['warning'])->toContain('minimum lead time')
        ->and($quote->items()->sole()->product_revision_id)->toBe($product->live_revision_id)
        ->and($quote->media()->sole()->collection_name)->toBe('specifications');
});

it('merges a verified pending duplicate into the existing quotation', function (): void {
    Bus::fake();
    $buyer = User::factory()->unverified()->create();
    $active = Quotation::factory()->create(['customer_id' => $buyer->id, 'contact_email' => $buyer->email, 'requirements' => 'Original details']);
    $pending = Quotation::factory()->pendingVerification()->create(['contact_email' => $buyer->email, 'requirements' => 'Extra details']);
    foreach ([$active, $pending] as $quote) {
        $quote->items()->create(['customer_id' => $quote->customer_id, 'product_name' => 'Cotton bags', 'quantity' => 10, 'unit' => 'piece']);
    }
    $service = app(SubmissionService::class);
    $service->sendCode($pending, null);
    $code = SentCodes::latestFor($buyer->email);
    expect($code)->toBeString();
    $result = $service->verify(null, 'guest:example', $pending->id, (string) Str::uuid(), (string) $code);
    expect($result['code'])->toBe($active->code)
        ->and($active->refresh()->requirements)->toBe("Original details\n\nExtra details")
        ->and($pending->fresh())->toBeNull()->and($buyer->refresh()->hasVerifiedEmail())->toBeTrue();
});

it('refuses verification for a quotation email that now belongs to staff', function (): void {
    $staff = User::factory()->staff()->create();
    $pending = Quotation::factory()->pendingVerification()->create(['contact_email' => $staff->email]);
    expectQuotationField('email', fn () => app(SubmissionService::class)->verify(null, 'guest:example', $pending->id, (string) Str::uuid(), '000000'));
    expect($pending->refresh()->status)->toBe(QuotationStatus::PendingVerification);
});

it('retains override permissions when editing an existing draft', function (bool $taxOverride): void {
    [$quote, $source] = quotationOfferSource();
    $admin = User::factory()->staff()->create();
    $sales = User::factory()->staff(Roles::SALES)->create();
    $builder = app(OfferBuilder::class);
    $header = quotationOfferHeader();
    $line = ['response_line_id' => $source->id];
    $offer = $builder->saveDraft($admin, $quote, $taxOverride ? [
        ...$header, 'tax_treatment' => TaxTreatment::InterState->value, 'tax_override_reason' => 'Reviewed destination',
    ] : $header, [$taxOverride ? $line : [...$line, 'customer_unit_price' => '18.00', 'override_reason' => 'Sample order']]);
    expect(fn () => $builder->saveDraft($sales, $quote, $header, [$line], draft: $offer))->toThrow(AuthorizationException::class);
    $offer->forceFill(['status' => OfferStatus::Superseded])->save();
    expect(fn () => $builder->saveDraft($admin, $quote, $header, [$line], draft: $offer))->toThrow(ConflictHttpException::class);
    $quote->lock_version++;
    expect(fn () => $builder->saveDraft($admin, $quote, $header, [$line]))->toThrow(ConflictHttpException::class);
})->with([true, false]);

it('blocks supplier messages after suspension and directs guest buyers to tracking', function (): void {
    [$quote, $source] = quotationOfferSource();
    $staff = User::factory()->staff()->create();
    $request = $source->response()->firstOrFail()->request()->firstOrFail();
    $request->vendor()->update(['status' => VendorStatus::Suspended]);
    $workspace = app(WorkspaceOperations::class);
    expectQuotationField('vendor_request_id', fn () => $workspace->send($staff, $quote, MessageChannel::Vendor, 'Revised packaging', $request->id));
    $customer = $quote->customer()->firstOrFail();
    $customer->forceFill(['is_guest' => true, 'password' => null])->save();
    $workspace->send($staff, $quote, MessageChannel::Customer, 'Revised packaging');
    Notification::assertSentTo($customer, QuotationReminder::class, fn (QuotationReminder $notice): bool => $notice->toMail($customer)->actionUrl === route('storefront.quote.track'));
});

it('handles repeat decline and rejects assignment to closed quotations', function (): void {
    [$quote, $source] = quotationOfferSource();
    $request = $source->response()->firstOrFail()->request()->firstOrFail();
    $staff = User::factory()->staff()->create();
    $assignments = app(QuotationAssignments::class);
    $request->forceFill(['status' => VendorRequestStatus::Declined, 'decline_reason' => 'Unavailable'])->save();
    $assignments->decline($staff, $request->id, 'Changed reason');
    expect($request->refresh()->decline_reason)->toBe('Unavailable');
    $quote->forceFill(['status' => QuotationStatus::Cancelled])->save();
    expectQuotationField('vendor_ids', fn () => $assignments->assign($staff, $quote, [$request->vendor_id], 'Revised brief', now()->addDay()));
});

it('requires a current sent offer for decisions and withdraws it on cancellation', function (): void {
    [$quote] = quotationOfferSource();
    $quote->forceFill(['status' => QuotationStatus::QuoteSent])->save();
    $workflow = app(QuotationWorkflow::class);
    $staff = User::factory()->staff()->create();
    expect(fn () => $workflow->transition($quote, QuotationStatus::Expired, $staff))->toThrow(HttpException::class)
        ->and(fn () => $workflow->transition($quote, QuotationStatus::Rejected, $staff))->toThrow(ConflictHttpException::class);
    $offer = $quote->offers()->make(['customer_id' => $quote->customer_id, 'revision' => 1, 'number' => $quote->code.'-R1']);
    $offer->forceFill(['status' => OfferStatus::Sent, 'sent_at' => now()])->save();
    $workflow->transition($quote, QuotationStatus::Cancelled, $staff, 'Scope changed');
    expect($offer->refresh()->status)->toBe(OfferStatus::Withdrawn)->and($offer->withdrawn_at)->not->toBeNull();
});

it('rechecks supplier deadlines after selecting maintenance candidates', function (string $changed): void {
    [$quote, $source] = quotationOfferSource();
    $request = $source->response()->firstOrFail()->request()->firstOrFail();
    $request->forceFill(['status' => VendorRequestStatus::Pending, 'respond_by' => now()->subMinute()])->save();

    // Model a second worker committing between the candidate scan and the locked reread.
    $updates = $changed === 'extended' ? ['respond_by' => now()->addYear()] : ['overdue_notified_at' => now()];
    QuotationVendorRequest::retrieved(function (QuotationVendorRequest $candidate) use ($request, $updates): void {
        if ($candidate->id === $request->id && $candidate->respond_by->isPast() && $candidate->overdue_notified_at === null) {
            QuotationVendorRequest::query()->whereKey($request->id)->update($updates);
        }
    });
    app(QuotationMaintenance::class)->deadlines();
    expect($request->refresh()->status)->toBe(VendorRequestStatus::Pending)
        ->and($quote->refresh()->closed_at)->toBeNull();
    Notification::assertNothingSent();
})->with(['extended', 'already notified']);

it('leaves an offer alone if the quote or revision changes before the maintenance lock', function (bool $revisionChanged): void {
    [$quote] = quotationOfferSource();
    $quote->forceFill(['status' => QuotationStatus::QuoteSent])->save();
    $offer = $quote->offers()->make(['customer_id' => $quote->customer_id, 'revision' => 1, 'number' => $quote->code.'-R1', 'valid_until' => today()->subDay()]);
    $offer->forceFill(['status' => OfferStatus::Sent, 'sent_at' => now()])->save();
    QuotationOffer::retrieved(function (QuotationOffer $candidate) use ($offer, $quote, $revisionChanged): void {
        if ($candidate->id === $offer->id) {
            if ($revisionChanged) {
                QuotationOffer::query()->whereKey($offer->id)->update(['status' => OfferStatus::Superseded]);
            } else {
                Quotation::query()->whereKey($quote->id)->update(['status' => QuotationStatus::Cancelled]);
            }
        }
    });
    app(QuotationMaintenance::class)->offers();
    expect($offer->refresh()->expired_at)->toBeNull()
        ->and($quote->statusHistory()->count())->toBe(0);
    Notification::assertNothingSent();
})->with([true, false]);

it('retains a request verified between retention selection and deletion', function (): void {
    $pending = Quotation::factory()->pendingVerification()->create(['created_at' => now()->subDays(2)]);
    $buyer = User::factory()->create();
    $verified = Quotation::factory()->create();
    Quotation::retrieved(function (Quotation $candidate) use ($pending, $buyer, $verified): void {
        if ($candidate->id === $pending->id && $candidate->status === QuotationStatus::PendingVerification) {
            Quotation::query()->whereKey($pending->id)->update([
                'code' => $verified->code.'-V', 'customer_id' => $buyer->id, 'status' => QuotationStatus::New, 'verified_at' => now(),
            ]);
        }
    });
    app(QuotationMaintenance::class)->retention();
    expect($pending->refresh()->status)->toBe(QuotationStatus::New);
});

it('expires an offer without notifying a suspended buyer', function (): void {
    $buyer = User::factory()->suspended()->create();
    $quote = Quotation::factory()->create(['customer_id' => $buyer->id, 'status' => QuotationStatus::QuoteSent])->refresh();
    $offer = $quote->offers()->make(['customer_id' => $buyer->id, 'revision' => 1, 'number' => $quote->code.'-R1', 'valid_until' => today()->subDay()]);
    $offer->forceFill(['status' => OfferStatus::Sent, 'sent_at' => now()])->save();
    app(QuotationMaintenance::class)->offers();
    expect($offer->refresh()->status)->toBe(OfferStatus::Expired);
    Notification::assertNothingSent();
});
