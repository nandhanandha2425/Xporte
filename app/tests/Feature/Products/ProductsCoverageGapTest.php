<?php

use App\Auth\Roles;
use App\Domain\Products\InventoryService;
use App\Domain\Products\LowInventoryAlerts;
use App\Domain\Products\ProductDuplicator;
use App\Domain\Products\RenditionPublisher;
use App\Domain\Products\RevisionDiff;
use App\Domain\Products\RevisionService;
use App\Enums\ModerationStatus;
use App\Enums\OfferingType;
use App\Enums\RevisionState;
use App\Enums\VendorStatus;
use App\Models\Media;
use App\Models\Product;
use App\Models\ProductInventory;
use App\Models\ProductOffering;
use App\Models\ProductOfferingPriceTier;
use App\Models\ProductRevision;
use App\Models\User;
use App\Models\Vendor;
use App\Support\Database\DatabaseContext;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Http\UploadedFile;
use Illuminate\Support\Facades\Notification;
use Illuminate\Support\Facades\Queue;
use Illuminate\Support\Facades\Storage;
use Illuminate\Validation\ValidationException;

uses(RefreshDatabase::class);

/** @return array{User, Vendor, RevisionService} */
function productsGapActor(): array
{
    $vendor = Vendor::factory()->status(VendorStatus::Approved)->create();
    $actor = User::factory()->vendor($vendor)->create()->fresh();
    app(DatabaseContext::class)->forUser($actor);

    return [$actor, $vendor, app(RevisionService::class)];
}

function productsGapStaff(): User
{
    return app(DatabaseContext::class)->asSystem(fn () => User::factory()->staff(Roles::SUPER_ADMIN)->create()->fresh());
}

function productsGapImage(Product|Vendor $owner, ModerationStatus $status = ModerationStatus::Clean): Media
{
    /** @var Media $media */
    $media = $owner->addMedia(UploadedFile::fake()->image('coverage.png', 80, 60))
        ->toMediaCollection($owner instanceof Vendor ? 'logo' : 'images', 'local');
    app(DatabaseContext::class)->asSystem(fn () => $media->forceFill(['moderation_status' => $status])->save());

    return $media;
}

/** @return array<string, mixed> */
function productsGapTree(): array
{
    return [
        'name' => 'Precision enclosure',
        'specifications' => [null, ['name' => ' '], ['group' => ' Housing ', 'name' => 'Material', 'value' => 'Steel']],
        'variants' => [null, ['attribute' => ' '], ['attribute' => 'Finish', 'values' => [' Blue ', 'Blue', '', 'Red']]],
        'tags' => [' Steel ', 'Steel', ''],
        'youtube_video_id' => ' ',
        'offerings' => [null, [], [
            'offering_type' => OfferingType::WhiteLabeling,
            'moq' => 10,
            'vendor_price_min' => '20',
            'vendor_price_max' => '30',
            'sample_available' => true,
            'sample_vendor_price' => '5',
            'customization_moq' => 20,
            'lead_time_min_days' => 2,
            'lead_time_max_days' => 5,
            'price_tiers' => [null, [], ['min_qty' => 10, 'max_qty' => 20, 'vendor_unit_price' => '20']],
            'customizations' => [null, ['description' => ' '], [
                'description' => ' Printed logo ', 'vendor_extra_charge' => '2.50', 'min_qty' => 20,
            ]],
        ]],
        'inventory' => [null, [], ['offering_type' => OfferingType::WhiteLabeling, 'quantity' => 30]],
    ];
}

it('copies and compares the full revision tree while preserving private source files', function () {
    Storage::fake('local');
    [$actor, $vendor, $service] = productsGapActor();
    $product = $service->createProduct($actor, $vendor, productsGapTree());
    $image = productsGapImage($product);
    $revision = $service->saveDraft($actor, $product->workingRevision, [
        'media_links' => [null, [], ['media_id' => $image->id, 'alt_text' => ' Blue enclosure '], ['media_id' => $image->id]],
    ]);
    expect($revision->mediaLinks)->toHaveCount(1)
        ->and($revision->variants->sole()->values)->toBe(['Blue', 'Red'])
        ->and($revision->tags)->toBe(['Steel']);

    $copy = app(ProductDuplicator::class)->duplicate($actor, $product->fresh());
    $copied = $copy->workingRevision;
    expect($copied->specifications->sole()->value)->toBe('Steel')
        ->and($copied->variants->sole()->values)->toBe(['Blue', 'Red'])
        ->and($copied->offerings->sole()->priceTiers->sole()->vendor_unit_price)->toBe('20.00')
        ->and($copied->offerings->sole()->customizations->sole()->description)->toBe('Printed logo')
        ->and($copy->inventory)->toHaveCount(0);
    Storage::disk('local')->assertExists($image->getPathRelativeToRoot());
    Storage::disk('local')->assertExists($copied->mediaLinks->sole()->media->getPathRelativeToRoot());

    $rows = collect(app(RevisionDiff::class)->compare($revision, $copied, true))->keyBy('label');
    expect($rows['Specifications']['after'])->toBe('[Housing] Material: Steel')
        ->and($rows['Variants']['after'])->toBe('Finish: Blue, Red')
        ->and($rows['Files & images']['changed'])->toBeTrue();
    $offering = $rows[OfferingType::WhiteLabeling->getLabel()]['after'];
    expect($offering)->toContain('₹20.00', '₹30.00', 'Lead 2–5d', 'Sample ₹5.00', '1 tier(s)', '1 custom option(s)');
    $withoutCosts = collect(app(RevisionDiff::class)->compare(null, $revision, false))->keyBy('label');
    expect($withoutCosts[OfferingType::WhiteLabeling->getLabel()]['after'])->toContain('Sample available')->not->toContain('₹');

    app(DatabaseContext::class)->asSystem(function () use ($product, $revision): void {
        $revision->forceFill(['state' => RevisionState::Approved])->save();
        $product->forceFill(['live_revision_id' => $revision->id, 'working_revision_id' => null])->save();
    });
    $working = $service->openWorkingRevision($actor, $product->fresh());
    expect($working->specifications)->toHaveCount(1)
        ->and($working->variants)->toHaveCount(1)
        ->and($working->mediaLinks)->toHaveCount(1)
        ->and($working->offerings->sole()->customizations)->toHaveCount(1);
    $working = $service->saveDraft($actor, $working, ['short_description' => 'Revised enclosure']);
    expect($service->submit($actor, $working)->state)->toBe(RevisionState::PendingApproval);
});

it('changes each structured diff section and formats request pricing', function () {
    [$actor, $vendor, $service] = productsGapActor();
    $product = $service->createProduct($actor, $vendor, productsGapTree());
    $baseline = $product->workingRevision->load('specifications', 'variants', 'offerings.priceTiers', 'offerings.customizations', 'mediaLinks');
    $candidate = app(DatabaseContext::class)->asSystem(fn () => ProductRevision::factory()->for($product)->create(['vendor_id' => $vendor->id, 'state' => RevisionState::Withdrawn]));
    $candidate->offerings()->create(['vendor_id' => $vendor->id, 'offering_type' => OfferingType::PreOrder, 'moq' => 1]);
    $rows = collect(app(RevisionDiff::class)->compare($baseline, $candidate, true))->keyBy('label');
    expect($rows['Specifications']['changed'])->toBeTrue()
        ->and($rows['Variants']['changed'])->toBeTrue()
        ->and($rows[OfferingType::PreOrder->getLabel()]['after'])->toContain('On request');
});

it('refuses duplication while a file is pending and skips rejected retired or missing files', function () {
    Storage::fake('local');
    [$actor, $vendor, $service] = productsGapActor();
    $product = $service->createProduct($actor, $vendor, ['name' => 'Enclosure']);
    $pending = productsGapImage($product, ModerationStatus::Pending);
    $revision = $service->saveDraft($actor, $product->workingRevision, ['media_links' => [['media_id' => $pending->id]]]);
    $count = Product::query()->count();
    expect(fn () => app(ProductDuplicator::class)->duplicate($actor, $product))->toThrow(ValidationException::class, 'Wait');
    expect(Product::query()->count())->toBe($count);
    app(DatabaseContext::class)->asSystem(fn () => $pending->forceFill(['moderation_status' => ModerationStatus::Rejected])->save());
    expect(app(ProductDuplicator::class)->duplicate($actor, $product)->workingRevision->mediaLinks)->toHaveCount(0);
    app(DatabaseContext::class)->asSystem(fn () => $pending->forceFill(['moderation_status' => ModerationStatus::Clean])->save());
    $pending->setCustomProperty('retired', true)->save();
    expect(app(ProductDuplicator::class)->duplicate($actor, $product)->workingRevision->mediaLinks)->toHaveCount(0);
    $pending->setCustomProperty('retired', false)->save();
    Storage::disk('local')->delete($pending->getPathRelativeToRoot());
    expect(app(ProductDuplicator::class)->duplicate($actor, $product)->workingRevision->mediaLinks)->toHaveCount(0);
    expect($revision->mediaLinks()->count())->toBe(1);
});

it('rejects invalid offering and tier combinations before submission', function (array $attributes, array $tiers, string $message) {
    // Invalid values are kept in memory because database constraints also reject some of them.
    $offering = new ProductOffering(['offering_type' => OfferingType::ReadyToShip, 'moq' => 1, ...$attributes]);
    $offering->setRelation('priceTiers', collect(array_map(fn (array $tier) => new ProductOfferingPriceTier($tier), $tiers)));
    $revision = new ProductRevision;
    $revision->setRelation('offerings', collect([$offering]));
    $validate = new ReflectionMethod(RevisionService::class, 'validateOfferings');
    expect(fn () => $validate->invoke(app(RevisionService::class), $revision))->toThrow(ValidationException::class, $message);
})->with([
    'zero MOQ' => [['moq' => 0], [], 'Minimum order quantity'],
    'negative price' => [['vendor_price_min' => '-1'], [], 'Prices cannot'],
    'reversed prices' => [['vendor_price_min' => '10', 'vendor_price_max' => '9'], [], 'Maximum price'],
    'maximum without minimum' => [['vendor_price_max' => '9'], [], 'Maximum price'],
    'reversed lead time' => [['lead_time_min_days' => 5, 'lead_time_max_days' => 2], [], 'Maximum lead time'],
    'negative sample' => [['offering_type' => OfferingType::WhiteLabeling, 'sample_available' => true, 'sample_vendor_price' => '-1'], [], 'Sample price'],
    'zero customization MOQ' => [['offering_type' => OfferingType::WhiteLabeling, 'customization_moq' => 0], [], 'Customization MOQ'],
    'reversed delivery' => [['offering_type' => OfferingType::PreOrder, 'available_from' => '2026-12-10', 'estimated_delivery_date' => '2026-12-09'], [], 'Estimated delivery'],
    'zero package' => [['package_quantity' => 0], [], 'Package quantity'],
    'zero tier quantity' => [[], [['min_qty' => 0, 'vendor_unit_price' => '1']], 'Price tiers need'],
    'negative tier price' => [[], [['min_qty' => 1, 'vendor_unit_price' => '-1']], 'Price tiers need'],
    'reversed tier' => [[], [['min_qty' => 3, 'max_qty' => 2, 'vendor_unit_price' => '1']], 'Tier maximum'],
    'overlapping tiers' => [[], [['min_qty' => 1, 'max_qty' => 5, 'vendor_unit_price' => '1'], ['min_qty' => 5, 'vendor_unit_price' => '1']], 'must not overlap'],
    'early open tier' => [[], [['min_qty' => 1, 'vendor_unit_price' => '1'], ['min_qty' => 5, 'vendor_unit_price' => '1']], 'Only the final'],
]);

it('rejects empty offerings and foreign media without changing the saved draft', function () {
    [$actor, $vendor, $service] = productsGapActor();
    $product = $service->createProduct($actor, $vendor, ['name' => 'Enclosure']);
    expect(fn () => $service->submit($actor, $product->workingRevision))->toThrow(ValidationException::class, 'at least one offering');
    expect(fn () => $service->saveDraft($actor, $product->workingRevision, ['media_links' => [['media_id' => PHP_INT_MAX]]]))
        ->toThrow(ValidationException::class, 'must belong');
    expect($product->workingRevision->fresh()->state)->toBe(RevisionState::Draft);
});

it('guards stale revision operations and invalid lifecycle transitions', function () {
    [$actor, $vendor, $service] = productsGapActor();
    $staff = productsGapStaff();
    $product = $service->createProduct($actor, $vendor, ['name' => 'Enclosure', 'offerings' => [['offering_type' => OfferingType::ReadyToShip]]]);
    $draft = $product->workingRevision;
    expect(fn () => $service->withdraw($actor, $draft))->toThrow(ValidationException::class, 'Only a pending');
    expect(fn () => $service->approve($staff, $draft))->toThrow(ValidationException::class, 'Only a pending');
    expect(fn () => $service->reject($staff, $draft, 'Fix details'))->toThrow(ValidationException::class, 'Only a pending');
    foreach ([' ', str_repeat('x', 2001)] as $reason) {
        expect(fn () => $service->reject($staff, $draft, $reason))->toThrow(ValidationException::class, 'rejection reason');
    }
    $pending = $service->submit($actor, $draft);
    expect(fn () => $service->saveDraft($actor, $pending, []))->toThrow(ValidationException::class, 'Only draft');
    expect(fn () => $service->submit($actor, $pending))->toThrow(ValidationException::class, 'Only a draft');
    foreach (['submit', 'withdraw', 'approve'] as $method) {
        expect(fn () => $service->{$method}($method === 'approve' ? $staff : $actor, $draft))->toThrow(ValidationException::class, 'Updated by someone else');
    }
    expect(fn () => $service->reject($staff, $draft, 'Fix details'))->toThrow(ValidationException::class, 'Updated by someone else');
    expect(fn () => $service->setPublished($actor, $product, true))->toThrow(ValidationException::class, 'Approve a revision');
    app(DatabaseContext::class)->asSystem(fn () => $product->forceFill(['lock_version' => 1])->save());
    $product->lock_version = 0;
    expect(fn () => $service->setPublished($actor, $product, true))->toThrow(ValidationException::class, 'Updated by someone else');
});

it('restores the working pointer and can withdraw when it no longer points at the pending revision', function () {
    [$actor, $vendor, $service] = productsGapActor();
    $product = $service->createProduct($actor, $vendor, ['name' => 'Enclosure', 'offerings' => [['offering_type' => OfferingType::ReadyToShip]]]);
    app(DatabaseContext::class)->asSystem(fn () => $product->forceFill(['working_revision_id' => null])->save());
    $draft = $service->openWorkingRevision($actor, $product);
    expect($product->fresh()->working_revision_id)->toBe($draft->id);
    $pending = $service->submit($actor, $draft);
    app(DatabaseContext::class)->asSystem(fn () => $product->forceFill(['working_revision_id' => null])->save());
    expect($service->withdraw($actor, $pending)->state)->toBe(RevisionState::Withdrawn);
});

it('blocks unapproved supplier creation submission approval and publication', function () {
    [$actor, $vendor, $service] = productsGapActor();
    $staff = productsGapStaff();
    $product = $service->createProduct($actor, $vendor, ['name' => 'Enclosure', 'offerings' => [['offering_type' => OfferingType::ReadyToShip]]]);
    $pending = $service->submit($actor, $product->workingRevision);
    app(DatabaseContext::class)->asSystem(fn () => $vendor->forceFill(['status' => VendorStatus::Suspended])->save());
    expect(fn () => $service->createProduct($staff, $vendor, []))->toThrow(ValidationException::class, 'Only approved suppliers');
    expect(fn () => $service->submit($staff, $pending))->toThrow(ValidationException::class, 'Only approved suppliers');
    expect(fn () => $service->approve($staff, $pending))->toThrow(ValidationException::class, 'Approve the supplier');
    app(DatabaseContext::class)->asSystem(fn () => $product->forceFill(['live_revision_id' => $pending->id])->save());
    expect(fn () => $service->setPublished($staff, $product, true))->toThrow(ValidationException::class, 'unapproved suppliers');
});

it('checks rejected uploads pending uploads text moderation and unreviewed videos', function () {
    Storage::fake('local');
    Queue::fake();
    [$actor, $vendor, $service] = productsGapActor();
    $staff = productsGapStaff();
    $product = $service->createProduct($actor, $vendor, ['name' => 'Enclosure', 'offerings' => [['offering_type' => OfferingType::ReadyToShip]]]);
    $image = productsGapImage($product, ModerationStatus::Rejected);
    $draft = $service->saveDraft($actor, $product->workingRevision, ['media_links' => [['media_id' => $image->id]]]);
    expect(fn () => $service->submit($actor, $draft))->toThrow(ValidationException::class, 'Remove rejected files');
    app(DatabaseContext::class)->asSystem(fn () => $image->forceFill(['moderation_status' => ModerationStatus::Pending])->save());
    $pending = $service->submit($actor, $draft);
    expect(fn () => $service->approve($staff, $pending))->toThrow(ValidationException::class, 'All attached files');
    app(DatabaseContext::class)->asSystem(fn () => $product->forceFill(['live_revision_id' => $pending->id])->save());
    expect(fn () => $service->setPublished($staff, $product, true))->toThrow(ValidationException::class, 'All attached media');
    app(DatabaseContext::class)->asSystem(fn () => $pending->forceFill(['moderation_status' => ModerationStatus::Flagged])->save());
    expect(fn () => $service->approve($staff, $pending))->toThrow(ValidationException::class, 'Resolve revision moderation');
    expect(fn () => $service->setPublished($staff, $product, true))->toThrow(ValidationException::class, 'Resolve moderation');
    $image->setCustomProperty('retired', true)->save();
    app(DatabaseContext::class)->asSystem(fn () => $pending->forceFill(['moderation_status' => ModerationStatus::Clean, 'youtube_video_id' => 'dQw4w9WgXcQ'])->save());
    expect(fn () => $service->approve($staff, $pending))->toThrow(ValidationException::class, 'YouTube video');
    app(DatabaseContext::class)->asSystem(fn () => $pending->forceFill(['youtube_video_id' => null])->save());
    expect($service->approve($staff, $pending, publish: false)->live_revision_id)->toBe($pending->id);
});

it('creates missing inventory rows and normalizes quantities and optional fields', function () {
    [$actor, $vendor, $service] = productsGapActor();
    $product = $service->createProduct($actor, $vendor, ['name' => 'Enclosure']);
    $inventory = app(InventoryService::class)->updateInventory($actor, $product, OfferingType::WhiteLabeling, [
        'quantity' => -3, 'low_stock_threshold' => -2, 'warehouse_label' => ' ', 'available_from' => '',
    ]);
    expect($inventory->quantity)->toBe(0)->and($inventory->low_stock_threshold)->toBe(0)
        ->and($inventory->warehouse_label)->toBeNull()->and($inventory->available_from)->toBeNull()->and($inventory->lock_version)->toBe(0);
    $updated = app(InventoryService::class)->updateInventory($actor, $product, OfferingType::WhiteLabeling, ['quantity' => 8]);
    expect($updated->id)->toBe($inventory->id)->and($updated->lock_version)->toBe(1)->and($updated->low_stock_threshold)->toBeNull();
});

it('does not mark low inventory notified for unavailable offerings or suppliers without recipients', function () {
    Notification::fake();
    $vendor = Vendor::factory()->status(VendorStatus::Approved)->create();
    $product = Product::factory()->published()->create(['vendor_id' => $vendor->id]);
    $inventory = ProductInventory::factory()->for($product)->create(['quantity' => 0]);
    $alerts = app(LowInventoryAlerts::class);
    $alerts->notify();
    expect($inventory->fresh()->low_notice_on)->toBeNull();
    $product->forceFill(['live_revision_id' => null])->save();
    $alerts->notify();
    expect($inventory->fresh()->low_notice_on)->toBeNull();
    Notification::assertNothingSent();
});

it('publishes approved vendor logos and excludes pending product images', function () {
    Storage::fake('local');
    Storage::fake('public');
    [$actor, $vendor, $service] = productsGapActor();
    $publisher = app(RenditionPublisher::class);
    expect($publisher->publishVendorLogo($vendor))->toBe(['url' => null, 'placeholder' => null]);
    $logo = productsGapImage($vendor);
    $result = $publisher->publishVendorLogo($vendor);
    expect($result['url'])->toStartWith('/storage/vendors/'.$vendor->id.'/')
        ->and($result['placeholder'])->toStartWith('data:image/webp;base64,');
    $product = $service->createProduct($actor, $vendor, ['name' => 'Enclosure']);
    $image = productsGapImage($product, ModerationStatus::Pending);
    $revision = $service->saveDraft($actor, $product->workingRevision, ['media_links' => [['media_id' => $image->id]]]);
    expect($publisher->publishRevisionImages($product, $revision))->toBe([]);
    $logo->setCustomProperty('retired', true)->save();
    expect($publisher->publishVendorLogo($vendor))->toBe(['url' => null, 'placeholder' => null]);

    // A missing or corrupt rendition has no dimensions or placeholder.
    $dimensions = new ReflectionMethod(RenditionPublisher::class, 'dimensions');
    $placeholder = new ReflectionMethod(RenditionPublisher::class, 'placeholder');
    expect($dimensions->invoke($publisher, 'missing.webp'))->toBe([null, null])
        ->and($placeholder->invoke($publisher, 'missing.webp'))->toBeNull();
    Storage::disk('public')->put('corrupt.webp', 'not an image');
    expect($dimensions->invoke($publisher, 'corrupt.webp'))->toBe([null, null])
        ->and($placeholder->invoke($publisher, 'corrupt.webp'))->toBeNull();
});

it('blocks contact details nested inside specifications variants and customizations', function (string $section) {
    [$actor, $vendor, $service] = productsGapActor();
    $data = productsGapTree();
    if ($section === 'specifications') {
        $data['specifications'] = [['name' => 'Support', 'value' => 'sales@example.com']];
    } elseif ($section === 'variants') {
        $data['variants'] = [['attribute' => 'Contact', 'values' => ['sales@example.com']]];
    } else {
        $data['offerings'] = [[
            'offering_type' => OfferingType::WhiteLabeling,
            'customizations' => [['description' => 'Email sales@example.com']],
        ]];
    }
    $product = $service->createProduct($actor, $vendor, $data);
    expect(fn () => $service->submit($actor, $product->workingRevision))->toThrow(ValidationException::class, 'Remove contact details');
    expect($product->workingRevision->fresh()->state)->toBe(RevisionState::Draft);
})->with(['specifications', 'variants', 'customizations']);

it('leaves low inventory notices due when the live offering is absent paused or the supplier is suspended', function (string $condition) {
    Notification::fake();
    $user = User::factory()->vendor()->create();
    $product = Product::factory()->published()->create(['vendor_id' => $user->vendor_id]);
    $inventory = ProductInventory::factory()->for($product)->create(['quantity' => 0]);
    if ($condition === 'absent') {
        $product->liveRevision->offerings()->delete();
    } elseif ($condition === 'paused') {
        $product->offeringControls()->create([
            'vendor_id' => $product->vendor_id,
            'offering_type' => OfferingType::ReadyToShip,
            'is_paused' => true,
        ]);
    } else {
        $product->vendor->forceFill(['status' => VendorStatus::Suspended])->save();
    }
    app(LowInventoryAlerts::class)->notify();
    expect($inventory->fresh()->low_notice_on)->toBeNull();
    Notification::assertNothingSent();
})->with(['absent', 'paused', 'suspended']);

it('opens a new editable tree from a withdrawn revision when there is no live revision', function () {
    [$actor, $vendor, $service] = productsGapActor();
    $product = $service->createProduct($actor, $vendor, productsGapTree());
    $withdrawn = $service->withdraw($actor, $service->submit($actor, $product->workingRevision));
    $working = $service->openWorkingRevision($actor, $product->fresh());
    expect($working->number)->toBe(2)->and($working->based_on_revision_id)->toBeNull()
        ->and($working->specifications->sole()->value)->toBe($withdrawn->specifications->sole()->value)
        ->and($working->state)->toBe(RevisionState::Draft);
});
