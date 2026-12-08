<?php

use App\Auth\Roles;
use App\Domain\Catalog\CatalogProjector;
use App\Domain\Moderation\ModerationPipeline;
use App\Domain\Moderation\QuarantineUploads;
use App\Domain\Moderation\ReviewVideo;
use App\Domain\Moderation\Scanners\YouTube;
use App\Domain\Products\RevisionService;
use App\Domain\Vendors\VendorLifecycle;
use App\Enums\OfferingType;
use App\Enums\OfferStatus;
use App\Enums\QuotationStatus;
use App\Enums\ReviewDecision;
use App\Enums\StockStatus;
use App\Enums\VendorStatus;
use App\Filament\Vendor\Resources\InventoryResource\Pages\ListInventory;
use App\Jobs\RecalculateCatalogPrices;
use App\Jobs\RefreshYoutubeVideo;
use App\Jobs\ScanUpload;
use App\Models\Catalog\CatalogProduct;
use App\Models\Catalog\CatalogVendor;
use App\Models\Category;
use App\Models\MarkupRule;
use App\Models\ModerationScan;
use App\Models\Quotation;
use App\Models\QuotationOffer;
use App\Models\User;
use App\Models\Vendor;
use App\Models\YoutubeVideo;
use App\Support\Database\DatabaseContext;
use App\Support\Database\Dialect;
use Filament\Actions\Testing\TestAction;
use Filament\Facades\Filament;
use Illuminate\Http\UploadedFile;
use Illuminate\Support\Facades\Artisan;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Http;
use Illuminate\Support\Facades\Queue;
use Illuminate\Support\Facades\Storage;
use Livewire\Livewire;
use Tests\Concerns\RefreshDatabaseWithCatalog;

uses(RefreshDatabaseWithCatalog::class);

// These flows upload files and publish them, which requires the ClamAV/OCR pipeline in the container image.
// Shared hosting has no such pipeline: images are held for staff review instead (UPLOAD_MODERATION_PROFILE=shared),
// so the auto-clean path asserted here cannot occur there. Skipped rather than weakened.
beforeEach(function (): void {
    if (! Dialect::hasModerationTooling()) {
        $this->markTestSkipped('Requires the container moderation pipeline (ClamAV, Tesseract, zbar).');
    }
});

function makeCatalogTestPng(): UploadedFile
{
    return UploadedFile::fake()->image('catalog.png', 120, 80);
}

it('publishes PR-01 catalog data, applies PR-03 inventory and pausing, honors PR-07 suspension, and preserves sent offers in PC-04 repricing', function () {
    Storage::fake('local');
    Storage::fake('quarantine');
    Storage::fake('public');
    Queue::fake();
    Http::preventStrayRequests();
    config(['marketplace.youtube_key' => null]);
    Http::fake(['https://www.youtube.com/oembed*' => Http::response(['title' => 'Hydraulic Hose Demo', 'author_name' => 'Bharat Industrial'])]);

    $category = Category::factory()->create(['is_active' => true]);
    $vendor = Vendor::factory()->status(VendorStatus::Approved)->create(['company_name' => 'Bharat Industrial']);
    $owner = User::factory()->vendor($vendor)->create()->fresh();
    $staff = User::factory()->staff(Roles::CATALOG)->create()->fresh();
    $super = User::factory()->staff(Roles::SUPER_ADMIN)->create()->fresh();

    (new MarkupRule)->forceFill([
        'scope' => 'global',
        'offering_type' => null,
        'percent' => '10.00',
        'fixed_amount' => '0.00',
        'is_active' => true,
    ])->save();

    app(DatabaseContext::class)->forUser($owner);
    $revisions = app(RevisionService::class);
    $product = $revisions->createProduct($owner, $vendor, [
        'name' => 'Hydraulic Hose Assembly',
        'category_id' => $category->id,
        'unit' => 'piece',
        'country_of_origin' => 'IN',
        'youtube_video_id' => 'dQw4w9WgXcQ',
        'offerings' => [
            [
                'offering_type' => OfferingType::ReadyToShip->value,
                'moq' => 10,
                'vendor_price_min' => '100.00',
                'price_tiers' => [['min_qty' => 10, 'max_qty' => null, 'vendor_unit_price' => '100.00']],
            ],
            [
                'offering_type' => OfferingType::WhiteLabeling->value,
                'moq' => 50,
                'vendor_price_min' => '90.00',
            ],
        ],
        'inventory' => [
            [
                'offering_type' => OfferingType::ReadyToShip->value,
                'quantity' => 25,
                'low_stock_threshold' => 10,
                'warehouse_label' => 'PRIVATE-SHED-4',
            ],
        ],
    ]);

    $cleanImg = app(QuarantineUploads::class)->store($product, makeCatalogTestPng(), 'images');
    $revisions->saveDraft($owner, $product->workingRevision, [
        'media_links' => [['media_id' => $cleanImg->id, 'collection' => 'images', 'is_primary' => true]],
    ]);
    $rev = $revisions->submit($owner, $product->workingRevision->fresh());
    Queue::assertPushed(RefreshYoutubeVideo::class);

    app(DatabaseContext::class)->forUser($staff);
    $imgScan = ModerationScan::query()->whereMorphedTo('scannable', $cleanImg)->sole();
    (new ScanUpload($imgScan->id))->handle(app(ModerationPipeline::class));

    app(YouTube::class)->check('dQw4w9WgXcQ');
    $videoScan = ModerationScan::query()->where('scannable_type', (new YoutubeVideo)->getMorphClass())->latest('id')->firstOrFail();
    app(ReviewVideo::class)->decide($staff, $videoScan, ReviewDecision::Cleared, true, 'Verified video');

    $revisions->approve($staff, $rev->fresh(), publish: true);

    // Public mp_catalog sees marked-up price (100 * 1.10 = 110.00), webp image, visible YouTube ID, and stock
    $catalogProduct = CatalogProduct::query()->with('offerings')->where('product_id', $product->id)->sole();
    expect($catalogProduct->price_min)->toBe('99.00') // min across white labeling (90 * 1.10) & ready to ship (100 * 1.10)
        ->and($catalogProduct->price_max)->toBe('110.00')
        ->and($catalogProduct->youtube_video_id)->toBe('dQw4w9WgXcQ')
        ->and($catalogProduct->in_stock)->toBeTrue()
        ->and($catalogProduct->images)->toHaveCount(1)
        ->and($catalogProduct->images[0]['url'])->toStartWith('/storage/products/'.$product->id.'/');

    $relative = str_replace('/storage/', '', $catalogProduct->images[0]['url']);
    Storage::disk('public')->assertExists($relative);
    expect(CatalogVendor::query()->where('vendor_id', $vendor->id)->value('product_count'))->toBe(1);

    // PR-03: Instant stock update & pause/resume through InventoryResource (no revision created)
    Filament::setCurrentPanel('vendor');
    test()->actingAs($owner);
    app(DatabaseContext::class)->forUser($owner);

    $readyOffering = $product->fresh()->liveRevision->offerings->firstWhere('offering_type', OfferingType::ReadyToShip);
    $revCountBefore = $product->revisions()->count();

    Livewire::test(ListInventory::class)
        ->callAction(TestAction::make('updateInventory')->table($readyOffering), data: [
            'quantity' => 5,
            'low_stock_threshold' => 10,
            'warehouse_label' => 'PRIVATE-SHED-9',
        ])
        ->assertHasNoActionErrors();

    $catalogProduct->refresh();
    $readyCatalog = $catalogProduct->offerings->firstWhere('offering_type', OfferingType::ReadyToShip);
    expect($product->revisions()->count())->toBe($revCountBefore)
        ->and($readyCatalog->stock_status)->toBe(StockStatus::LowStock)
        ->and($readyCatalog->available_quantity)->toBe(5);

    Livewire::test(ListInventory::class)
        ->callAction(TestAction::make('togglePause')->table($readyOffering), data: ['reason' => 'Stock audit'])
        ->assertHasNoActionErrors();

    $catalogProduct->refresh();
    expect($catalogProduct->offerings->pluck('offering_type')->all())->toBe([OfferingType::WhiteLabeling]);

    // Resume ReadyToShip
    Livewire::test(ListInventory::class)
        ->callAction(TestAction::make('togglePause')->table($readyOffering))
        ->assertHasNoActionErrors();

    // PC-04: Current catalog prices change without modifying the snapshot the customer already received.
    app(DatabaseContext::class)->forUser($super);
    $quotation = Quotation::factory()->create(['status' => QuotationStatus::QuoteSent]);
    $offer = new QuotationOffer([
        'quotation_id' => $quotation->id,
        'customer_id' => $quotation->customer_id,
        'revision' => 1,
        'number' => $quotation->code.'-R1',
        'valid_until' => now()->addDays(15),
    ]);
    $offer->forceFill([
        'status' => OfferStatus::Sent,
        'subtotal' => '1100.00',
        'grand_total' => '1100.00',
        'sent_at' => now(),
    ])->save();
    $line = $offer->lines()->create([
        'customer_id' => $quotation->customer_id,
        'supplier_vendor_id' => $vendor->id,
        'description' => $catalogProduct->name,
        'offering_type' => OfferingType::ReadyToShip,
        'quantity' => 10,
        'unit' => 'piece',
        'vendor_unit_cost' => '100.00',
        'markup_percent' => '10.0000',
        'customer_unit_price' => '110.00',
        'line_total' => '1100.00',
    ]);
    $sentOffer = $offer->refresh()->getRawOriginal();
    $sentLine = $line->refresh()->getRawOriginal();

    MarkupRule::query()->where('scope', 'global')->update(['percent' => '25.00']);
    (new RecalculateCatalogPrices)->handle(app(CatalogProjector::class));

    $catalogProduct->refresh();
    expect($catalogProduct->price_max)->toBe('125.00')
        ->and($quotation->offers()->sole()->getRawOriginal())->toBe($sentOffer)
        ->and($offer->lines()->sole()->getRawOriginal())->toBe($sentLine);

    // Deactivate removes from catalog; reactivate brings it back; suspending vendor hides all products
    $revisions->setPublished($staff, $product->fresh(), false, 'Temporary halt');
    expect(CatalogProduct::query()->where('product_id', $product->id)->exists())->toBeFalse();

    $revisions->setPublished($staff, $product->fresh(), true);
    expect(CatalogProduct::query()->where('product_id', $product->id)->exists())->toBeTrue();

    // Artisan catalog:rebuild restores cleanly even if catalog_products truncated
    app(DatabaseContext::class)->asSystem(fn () => DB::table('catalog_products')->delete());
    Artisan::call('catalog:rebuild');
    expect(CatalogProduct::query()->where('product_id', $product->id)->exists())->toBeTrue();

    app(DatabaseContext::class)->forUser($super);
    app(VendorLifecycle::class)->suspend($super, $vendor->fresh(), 'Compliance hold');
    expect(CatalogVendor::query()->where('vendor_id', $vendor->id)->exists())->toBeFalse()
        ->and(CatalogProduct::query()->where('product_id', $product->id)->exists())->toBeFalse();
});
