<?php

use App\Auth\Roles;
use App\Domain\Moderation\ModerationPipeline;
use App\Domain\Moderation\QuarantineUploads;
use App\Domain\Moderation\ReviewProductText;
use App\Domain\Moderation\ReviewVideo;
use App\Domain\Moderation\Scanners\YouTube;
use App\Domain\Products\ProductDuplicator;
use App\Domain\Products\RevisionService;
use App\Enums\BusinessType;
use App\Enums\DbActor;
use App\Enums\ModerationStatus;
use App\Enums\OfferingType;
use App\Enums\ProductStatus;
use App\Enums\ReviewDecision;
use App\Enums\RevisionState;
use App\Enums\VendorStatus;
use App\Filament\Admin\Resources\ProductResource\Pages\ListProducts as AdminListProducts;
use App\Filament\Admin\Resources\ProductResource\Pages\ReviewProduct;
use App\Filament\Vendor\Pages\Auth\Register as VendorRegister;
use App\Filament\Vendor\Pages\CompanyProfile;
use App\Filament\Vendor\Pages\Dashboard as VendorDashboard;
use App\Filament\Vendor\Resources\ProductResource\Pages\CreateProduct as VendorCreateProduct;
use App\Filament\Vendor\Resources\ProductResource\Pages\EditProduct as VendorEditProduct;
use App\Filament\Vendor\Resources\ProductResource\Pages\ListProducts as VendorListProducts;
use App\Jobs\ScanUpload;
use App\Models\Category;
use App\Models\Media;
use App\Models\ModerationScan;
use App\Models\Product;
use App\Models\User;
use App\Models\Vendor;
use App\Models\YoutubeVideo;
use App\Support\Database\DatabaseContext;
use App\Support\Database\Dialect;
use Filament\Actions\Testing\TestAction;
use Filament\Facades\Filament;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Http\Testing\File;
use Illuminate\Http\UploadedFile;
use Illuminate\Support\Facades\Http;
use Illuminate\Support\Facades\Queue;
use Illuminate\Support\Facades\Storage;
use Illuminate\Validation\ValidationException;
use Livewire\Livewire;
use Tests\Support\DocumentFixture;

uses(RefreshDatabase::class);

// These flows upload files and publish them, which requires the ClamAV/OCR pipeline in the container image.
// Shared hosting has no such pipeline: images are held for staff review instead (UPLOAD_MODERATION_PROFILE=shared),
// so the auto-clean path asserted here cannot occur there. Skipped rather than weakened.
beforeEach(function (): void {
    if (! Dialect::hasModerationTooling()) {
        $this->markTestSkipped('Requires the container moderation pipeline (ClamAV, Tesseract, zbar).');
    }
});

function actInVendorPanel(Vendor $vendor): User
{
    app(DatabaseContext::class)->set(DbActor::System);
    $user = User::factory()->vendor($vendor)->create()->fresh();
    Filament::setCurrentPanel('vendor');
    test()->actingAs($user);
    app(DatabaseContext::class)->forUser($user);

    return $user;
}

function actInAdminPanel(string $role = Roles::CATALOG): User
{
    app(DatabaseContext::class)->set(DbActor::System);
    $user = User::factory()->staff($role)->create()->fresh();
    Filament::setCurrentPanel('admin');
    test()->actingAs($user);
    app(DatabaseContext::class)->forUser($user);

    return $user;
}

function makeTestPng(string $name = 'sample.png'): File
{
    return UploadedFile::fake()->image($name, 80, 60);
}

it('registers a supplier through the 4-step wizard and shows application status and resubmit on rejection', function () {
    Storage::fake('local');
    Storage::fake('quarantine');
    Queue::fake();

    $category = Category::factory()->create(['name' => 'Packaging Boxes', 'is_active' => true]);
    $path = tempnam(sys_get_temp_dir(), 'vendor-fixture');
    DocumentFixture::pdf($path, ['Supplier registration']);
    $doc = UploadedFile::fake()->createWithContent('kyc.pdf', (string) file_get_contents($path));
    unlink($path);
    $logo = makeTestPng('logo.png');

    Filament::setCurrentPanel('vendor');

    Livewire::test(VendorRegister::class)
        ->fillForm([
            'name' => 'Asha Rao',
            'email' => 'asha@packaging.test',
            'password' => 'StrongPass123!',
            'passwordConfirmation' => 'StrongPass123!',
            'company_name' => 'Rao Packaging Co',
            'business_type' => BusinessType::Manufacturer->value,
            'year_established' => 2018,
            'category_ids' => [$category->id],
            'description' => 'Corrugated cartons and eco mailers for industrial shipments.',
            'owner_name' => 'Asha Rao',
            'business_email' => 'ops@packaging.test',
            'mobile' => '9876543210',
            'address_line1' => 'Plot 12, Industrial Area',
            'city' => 'Pune',
            'state_code' => '27',
            'pincode' => '411001',
            'gstin' => '27AAAPR1234F1Z5',
            'logo' => [$logo],
            'documents' => [$doc],
            'terms_accepted' => true,
        ])
        ->call('register')
        ->assertHasNoFormErrors()
        ->assertRedirect('/vendor');

    $vendor = Vendor::query()->where('company_name', 'Rao Packaging Co')->sole();
    expect($vendor->status)->toBe(VendorStatus::Pending)
        ->and($vendor->categories()->pluck('categories.id')->all())->toBe([$category->id])
        ->and($vendor->media()->where('collection_name', 'logo')->count())->toBe(1)
        ->and($vendor->media()->where('collection_name', 'documents')->count())->toBe(1);

    $user = User::query()->where('email', 'asha@packaging.test')->sole();
    test()->actingAs($user);
    app(DatabaseContext::class)->forUser($user);

    Livewire::test(VendorDashboard::class)
        ->assertSee('Pending review')
        ->assertDontSee('Update & resubmit application');

    app(DatabaseContext::class)->asSystem(fn () => $vendor->forceFill([
        'status' => VendorStatus::Rejected,
        'rejection_reason' => 'Upload clearer registration certificate.',
    ])->save());

    Livewire::test(VendorDashboard::class)
        ->assertSee('Upload clearer registration certificate.')
        ->callAction('resubmitApplication', data: [
            'company_name' => 'Rao Packaging Co',
            'business_type' => BusinessType::Manufacturer->value,
            'description' => 'Updated corrugated carton details.',
            'owner_name' => 'Asha Rao',
            'business_email' => 'ops@packaging.test',
            'mobile' => '9876543210',
        ])
        ->assertHasNoActionErrors();

    expect($vendor->fresh()->status)->toBe(VendorStatus::Pending);
});

it('queues public company profile changes for approval while saving private fields immediately', function () {
    Storage::fake('local');
    Storage::fake('quarantine');
    $vendor = Vendor::factory()->status(VendorStatus::Approved)->create([
        'company_name' => 'Apex Brass Works',
        'business_type' => BusinessType::Manufacturer,
        'description' => 'Precision CNC turned components.',
        'owner_name' => 'Rohan Mehta',
        'business_email' => 'rohan@apex.test',
        'mobile' => '9820012345',
        'address_line1' => 'Unit 9',
        'city' => 'Rajkot',
        'state_code' => '24',
        'pincode' => '360001',
    ]);
    actInVendorPanel($vendor);

    Livewire::test(CompanyProfile::class)
        ->fillForm([
            'mobile' => '9820099999',
        ])
        ->call('save')
        ->assertHasNoFormErrors();

    $vendor->refresh();
    expect($vendor->mobile)->toBe('9820099999')
        ->and($vendor->pending_changes)->toBeNull();

    Livewire::test(CompanyProfile::class)
        ->fillForm([
            'company_name' => 'Apex Brass International',
            'description' => 'ISO certified precision brass components.',
        ])
        ->call('save')
        ->assertHasNoFormErrors();

    $vendor->refresh();
    expect($vendor->company_name)->toBe('Apex Brass Works')
        ->and($vendor->pending_changes['company_name'])->toBe('Apex Brass International');
});

it('runs PR-01 and PR-02 revision creation, no-changes guard, withdrawal, diff, swap and rejection', function () {
    Storage::fake('local');
    Storage::fake('quarantine');
    $category = Category::factory()->create(['is_active' => true]);
    $vendor = Vendor::factory()->status(VendorStatus::Approved)->create();
    $vendorUser = actInVendorPanel($vendor);

    // PR-01: Create product via wizard
    Livewire::test(VendorCreateProduct::class)
        ->fillForm([
            'selected_offerings' => [OfferingType::ReadyToShip->value, OfferingType::WhiteLabeling->value],
            'name' => 'Industrial Pallet Wrap',
            'category_id' => $category->id,
            'unit' => 'roll',
            'country_of_origin' => 'IN',
            'short_description' => 'Heavy duty stretch film.',
            'offering_ready_to_ship' => [
                'moq' => 20,
                'vendor_price_min' => 240,
                'vendor_price_max' => 280,
                'lead_time_min_days' => 2,
                'lead_time_max_days' => 5,
                'initial_quantity' => 500,
                'initial_warehouse_label' => 'WH-NORTH-1',
            ],
            'offering_white_labeling' => [
                'moq' => 100,
                'vendor_price_min' => 210,
                'sample_available' => true,
                'sample_vendor_price' => 300,
            ],
            'submit_now' => true,
        ])
        ->call('create')
        ->assertHasNoFormErrors();

    $product = Product::query()->sole();
    $rev1 = $product->workingRevision;
    expect($rev1)->not->toBeNull()
        ->and($rev1->number)->toBe(1)
        ->and($rev1->state)->toBe(RevisionState::PendingApproval)
        ->and($product->displayStatus())->toBe('Pending approval');

    // Vendor cannot edit while Rev 1 is pending approval without withdrawing first
    expect(fn () => app(RevisionService::class)->openWorkingRevision($vendorUser, $product->fresh()))
        ->toThrow(ValidationException::class, 'Withdraw');

    // Withdraw and re-submit
    Livewire::test(VendorListProducts::class)
        ->callAction(TestAction::make('withdraw')->table($product))
        ->assertHasNoActionErrors();
    expect($rev1->fresh()->state)->toBe(RevisionState::Withdrawn);

    // Open EditProduct -> reuses Draft Rev 2 with no edits -> No changes guard must block submitting unchanged live revision
    $staff = actInAdminPanel(Roles::CATALOG);
    $rev1New = app(RevisionService::class)->openWorkingRevision($vendorUser, $product->fresh());
    app(RevisionService::class)->submit($vendorUser, $rev1New);

    Livewire::test(ReviewProduct::class, ['record' => $product->id])
        ->assertSee('Industrial Pallet Wrap')
        ->callAction('approveAndPublish')
        ->assertHasNoActionErrors();

    $product->refresh();
    expect($product->status)->toBe(ProductStatus::Published)
        ->and($product->live_revision_id)->toBe($rev1New->id)
        ->and($product->working_revision_id)->toBeNull();

    // PR-02: Edit live product -> creates Rev 2 draft while Rev 1 remains live
    actInVendorPanel($vendor);
    $userForEdit = auth()->user();
    $rev2 = app(RevisionService::class)->openWorkingRevision($userForEdit, $product->fresh());
    expect($rev2->id)->not->toBe($product->live_revision_id)
        ->and($product->fresh()->updateBadge())->toBe('Update draft');

    // Unchanged submit throws "No changes"
    Livewire::test(VendorListProducts::class)
        ->callAction(TestAction::make('submit')->table($product->fresh()))
        ->assertHasErrors();

    // Save actual edit and submit -> Admin sees diff and rejects first
    Livewire::test(VendorEditProduct::class, ['record' => $product->id])
        ->fillForm([
            'name' => 'Industrial Pallet Wrap Pro',
            'short_description' => 'Puncture-resistant stretch film.',
        ])
        ->call('save')
        ->assertHasNoFormErrors()
        ->callAction('submit')
        ->assertHasNoActionErrors();

    expect($product->fresh()->updateBadge())->toBe('Update pending');

    actInAdminPanel(Roles::CATALOG);
    Livewire::test(ReviewProduct::class, ['record' => $product->id])
        ->assertSee('Industrial Pallet Wrap')
        ->assertSee('Industrial Pallet Wrap Pro')
        ->callAction('reject', data: ['reason' => 'Clarify film thickness in specifications.'])
        ->assertHasNoActionErrors();

    expect($rev2->fresh()->state)->toBe(RevisionState::Rejected)
        ->and($product->fresh()->updateBadge())->toBe('Update rejected')
        ->and($product->fresh()->live_revision_id)->toBe($rev1New->id);

    // Fix & resubmit -> Approve swaps live revision and supersedes previous
    actInVendorPanel($vendor);
    Livewire::test(VendorEditProduct::class, ['record' => $product->id])
        ->assertSee('Clarify film thickness in specifications.')
        ->fillForm([
            'specifications' => [['group' => 'Material', 'name' => 'Thickness', 'value' => '23 micron']],
        ])
        ->call('save')
        ->callAction('submit')
        ->assertHasNoActionErrors();

    actInAdminPanel(Roles::CATALOG);
    Livewire::test(AdminListProducts::class)
        ->callAction(TestAction::make('approveAndPublish')->table($product->fresh()))
        ->assertHasNoActionErrors();

    $product->refresh();
    expect($product->live_revision_id)->toBe($rev2->id)
        ->and($rev1New->fresh()->state)->toBe(RevisionState::Superseded)
        ->and($product->working_revision_id)->toBeNull();
});

it('serves PR-06 private previews and signed images without leaking vendor private fields', function () {
    Storage::fake('local');
    Storage::fake('quarantine');
    Storage::fake('public');

    $category = Category::factory()->create(['is_active' => true]);
    $vendor = Vendor::factory()->status(VendorStatus::Approved)->create([
        'company_name' => 'Precision Metals',
        'business_email' => 'secret-vendor@metals.test',
        'mobile' => '9988776655',
        'gstin' => '27AAACP1234F1Z2',
    ]);
    $owner = actInVendorPanel($vendor);

    $product = app(RevisionService::class)->createProduct($owner, $vendor, [
        'name' => 'Stainless Flange',
        'category_id' => $category->id,
        'unit' => 'piece',
        'country_of_origin' => 'IN',
        'offerings' => [[
            'offering_type' => OfferingType::ReadyToShip->value,
            'moq' => 10,
            'vendor_price_min' => '100.00',
            'price_tiers' => [['min_qty' => 10, 'max_qty' => null, 'vendor_unit_price' => '100.00']],
        ]],
        'inventory' => [[
            'offering_type' => OfferingType::ReadyToShip->value,
            'quantity' => 50,
            'warehouse_label' => 'SECRET-BIN-A9',
        ]],
    ]);

    $uploads = app(QuarantineUploads::class);
    $pendingImg = $uploads->store($product, makeTestPng('clean.png'), 'images');
    app(DatabaseContext::class)->asSystem(function () use ($pendingImg): void {
        $scan = ModerationScan::query()->whereMorphedTo('scannable', $pendingImg)->sole();
        (new ScanUpload($scan->id))->handle(app(ModerationPipeline::class));
    });
    $rejectedImg = $uploads->store($product, makeTestPng('bad.png'), 'images');
    app(DatabaseContext::class)->asSystem(fn () => $rejectedImg->forceFill(['moderation_status' => ModerationStatus::Rejected])->save());

    app(RevisionService::class)->saveDraft($owner, $product->workingRevision, [
        'media_links' => [
            ['media_id' => $pendingImg->id, 'collection' => 'images', 'is_primary' => true],
            ['media_id' => $rejectedImg->id, 'collection' => 'images', 'is_primary' => false],
        ],
    ]);
    $rev = $product->workingRevision->fresh();

    // Owner gets 200 with preview banner, noindex/no-store, SecureFiles URLs, and NO private vendor data or warehouse
    $response = test()->actingAs($owner)->get(route('products.preview', $rev));
    $response->assertOk()
        ->assertSee('Preview · Rev 1 · Draft')
        ->assertSee('Stainless Flange')
        ->assertSee('/files/'.$pendingImg->uuid)
        ->assertDontSee('/files/'.$rejectedImg->uuid)
        ->assertDontSee('/storage/products/')
        ->assertDontSee('secret-vendor@metals.test')
        ->assertDontSee('9988776655')
        ->assertDontSee('27AAACP1234F1Z2')
        ->assertDontSee('SECRET-BIN-A9');
    expect(strtolower((string) $response->headers->get('X-Robots-Tag')))->toContain('noindex');
    expect($response->headers->get('Cache-Control'))->toContain('no-store');

    $imagePath = '/files/'.$pendingImg->uuid;
    preg_match('~\bsrc="([^"]*'.preg_quote($imagePath, '~').'\?[^" ]+)"~', (string) $response->getContent(), $imageSource);
    expect($imageSource)->toHaveCount(2);
    $imageUrl = html_entity_decode($imageSource[1], ENT_QUOTES | ENT_HTML5);
    $imageBytes = Storage::disk('local')->get($pendingImg->refresh()->getPathRelativeToRoot());
    expect($imageBytes)->not->toBeEmpty();
    test()->get($imageUrl)->assertOk()->assertHeader('Content-Type', 'image/png')->assertStreamedContent($imageBytes);

    // Catalog staff can also preview; customer and other vendor are denied
    app(DatabaseContext::class)->set(DbActor::System);
    $staff = User::factory()->staff(Roles::CATALOG)->create()->fresh();
    test()->actingAs($staff)->get(route('products.preview', $rev))->assertOk();

    app(DatabaseContext::class)->set(DbActor::System);
    $otherVendor = User::factory()->vendor(Vendor::factory()->status(VendorStatus::Approved)->create())->create()->fresh();
    $customer = User::factory()->create()->fresh();

    expect(test()->actingAs($otherVendor)->get(route('products.preview', $rev))->getStatusCode())->toBeIn([403, 404]);
    test()->get($imageUrl)->assertNotFound();
    expect(test()->actingAs($customer)->get(route('products.preview', $rev))->getStatusCode())->toBeIn([403, 404]);
});

it('implements PR-05 duplicate without inventory or retired media, and MD-06 approval gates', function () {
    Storage::fake('local');
    Storage::fake('quarantine');
    Http::preventStrayRequests();
    config(['marketplace.youtube_key' => null]);
    Http::fake(['https://www.youtube.com/oembed*' => Http::response(['title' => 'Valve Demo', 'author_name' => 'Copper Works'])]);

    $category = Category::factory()->create(['is_active' => true]);
    $vendor = Vendor::factory()->status(VendorStatus::Approved)->create();
    $owner = actInVendorPanel($vendor);

    $product = app(RevisionService::class)->createProduct($owner, $vendor, [
        'name' => 'Copper Valve',
        'category_id' => $category->id,
        'unit' => 'piece',
        'country_of_origin' => 'IN',
        'short_description' => 'Precision copper valve',
        'youtube_video_id' => 'dQw4w9WgXcQ',
        'offerings' => [[
            'offering_type' => OfferingType::ReadyToShip->value,
            'moq' => 5,
            'vendor_price_min' => '500.00',
        ]],
        'inventory' => [[
            'offering_type' => OfferingType::ReadyToShip->value,
            'quantity' => 90,
            'warehouse_label' => 'RACK-3',
        ]],
    ]);

    $img = app(QuarantineUploads::class)->store($product, makeTestPng('valve.png'), 'images');
    app(RevisionService::class)->saveDraft($owner, $product->workingRevision, [
        'short_description' => 'Precision brass and copper valve. Internal reference 123-456-789.',
        'media_links' => [['media_id' => $img->id, 'collection' => 'images', 'is_primary' => true]],
    ]);

    // Submit should flag borderline text and keep pending approval
    $rev = app(RevisionService::class)->submit($owner, $product->workingRevision->fresh());
    expect($rev->state)->toBe(RevisionState::PendingApproval);

    app(DatabaseContext::class)->asSystem(function () use ($img): void {
        $scan = ModerationScan::query()->whereMorphedTo('scannable', $img)->sole();
        (new ScanUpload($scan->id))->handle(app(ModerationPipeline::class));

    });
    $img->refresh();

    // Duplicate: copies non-retired media & structure, omits inventory
    $copy = app(ProductDuplicator::class)->duplicate($owner, $product->fresh());
    expect($copy->id)->not->toBe($product->id)
        ->and($copy->duplicated_from_id)->toBe($product->id)
        ->and($copy->live_revision_id)->toBeNull()
        ->and($copy->workingRevision->name)->toContain('(Copy)')
        ->and($copy->workingRevision->mediaLinks()->count())->toBe(1)
        ->and($copy->inventory()->count())->toBe(0);
    Storage::disk('local')->assertExists($img->getPathRelativeToRoot());

    // Staff cannot approve while media is still pending or text is flagged or YouTube video not approved (MD-06)
    $staff = actInAdminPanel(Roles::CATALOG);
    expect(fn () => app(RevisionService::class)->approve($staff, $rev->fresh()))
        ->toThrow(ValidationException::class);

    // Clear text scan + approve media + approve video -> now approve works
    $textScan = ModerationScan::query()->whereMorphedTo('scannable', $rev)->where('scanner', 'text')->sole();
    app(ReviewProductText::class)->clear($staff, $textScan, 'The number is a material reference.');
    app(YouTube::class)->check('dQw4w9WgXcQ');
    $videoScan = ModerationScan::query()->where('scannable_type', (new YoutubeVideo)->getMorphClass())->latest('id')->firstOrFail();
    app(ReviewVideo::class)->decide($staff, $videoScan, ReviewDecision::Cleared, true, 'Verified product demo.');

    $approved = app(RevisionService::class)->approve($staff, $rev->fresh(), publish: true);
    expect($approved->status)->toBe(ProductStatus::Published)
        ->and($approved->live_revision_id)->toBe($rev->id);
});
