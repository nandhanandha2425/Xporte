<?php

use App\Auth\Roles;
use App\Domain\Moderation\ModerationPipeline;
use App\Domain\Moderation\QuarantineUploads;
use App\Enums\ModerationStatus;
use App\Enums\OfferStatus;
use App\Enums\QuotationStatus;
use App\Enums\ReviewDecision;
use App\Enums\ScanStatus;
use App\Enums\VendorRequestStatus;
use App\Enums\VendorStatus;
use App\Filament\Admin\Resources\BannerResource\Pages\ListBanners;
use App\Filament\Admin\Resources\MarkupRuleResource\Pages\ListMarkupRules;
use App\Filament\Admin\Resources\ModerationScanResource\Pages\ListModerationScans;
use App\Filament\Admin\Resources\RoleResource;
use App\Filament\Admin\Resources\RoleResource\Pages\ListRoles;
use App\Filament\Admin\Widgets\OperationsOverview;
use App\Jobs\ScanUpload;
use App\Models\Banner;
use App\Models\ModerationReview;
use App\Models\ModerationScan;
use App\Models\Quotation;
use App\Models\QuotationFollowUp;
use App\Models\QuotationOffer;
use App\Models\QuotationVendorRequest;
use App\Models\Role;
use App\Models\User;
use App\Models\Vendor;
use App\Support\Database\DatabaseContext;
use App\Support\Database\Dialect;
use Filament\Actions\Testing\TestAction;
use Filament\Facades\Filament;
use Filament\Notifications\Notification;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Http\UploadedFile;
use Illuminate\Support\Facades\Queue;
use Illuminate\Support\Facades\Storage;
use Livewire\Livewire;
use Tests\Support\Personas;

uses(RefreshDatabase::class);

// These flows upload files and publish them, which requires the ClamAV/OCR pipeline in the container image.
// Shared hosting has no such pipeline: images are held for staff review instead (UPLOAD_MODERATION_PROFILE=shared),
// so the auto-clean path asserted here cannot occur there. Skipped rather than weakened.
beforeEach(function (): void {
    if (! Dialect::hasModerationTooling()) {
        $this->markTestSkipped('Requires the container moderation pipeline (ClamAV, Tesseract, zbar).');
    }
});

function actAsPanelStaff(string $persona): User
{
    $user = Personas::make($persona);
    assert($user instanceof User);
    Filament::setCurrentPanel('admin');
    test()->actingAs($user);
    app(DatabaseContext::class)->forUser($user);

    return $user;
}

it('forbids editing the super-admin role while allowing edits to other roles', function () {
    actAsPanelStaff('staff_super_admin');
    $superAdminRole = Role::query()->where('name', Roles::SUPER_ADMIN)->firstOrFail();
    $supportRole = Role::query()->where('name', Roles::SUPPORT)->firstOrFail();

    expect(RoleResource::canEdit($superAdminRole))->toBeFalse()
        ->and(RoleResource::canEdit($supportRole))->toBeTrue();

    Livewire::test(ListRoles::class)
        ->assertActionVisible(TestAction::make('edit')->table($supportRole))
        ->assertActionHidden(TestAction::make('edit')->table($superAdminRole))
        ->call('mountAction', 'edit', [], ['table' => true, 'recordKey' => (string) $superAdminRole->getKey()])
        ->assertSet('mountedActions', []);

    actAsPanelStaff('staff_admin');
    expect(RoleResource::canEdit($supportRole))->toBeFalse();
});

it('calculates markup via Test markup and authorizes the action', function () {
    actAsPanelStaff('staff_sales');

    Livewire::test(ListMarkupRules::class)
        ->callAction('calculator', data: [
            'vendor_price' => '100.00',
            'percent' => '10.00',
            'fixed' => '2.50',
        ])
        ->assertHasNoActionErrors()
        ->assertNotified(
            Notification::make()
                ->title('Customer unit price')
                ->body('₹113.00 before GST')
                ->success()
                ->persistent(),
        );

    actAsPanelStaff('staff_support');
    Livewire::test(ListMarkupRules::class)
        ->assertForbidden();
});

it('shows operations overview counts and attention items gated by staff permissions', function () {
    $staff = actAsPanelStaff('staff_super_admin');

    $vendor = Vendor::factory()->status(VendorStatus::Pending)->create(['company_name' => 'Pending Loom Co'])->fresh();
    $quotation = Quotation::factory()->create(['status' => QuotationStatus::UnderReview, 'spam_score' => 8])->fresh();

    (new QuotationVendorRequest([
        'quotation_id' => $quotation->id,
        'vendor_id' => $vendor->id,
        'quotation_code' => $quotation->code,
        'brief' => 'Need cotton yardage.',
        'respond_by' => now()->subHour(),
        'assigned_by' => $staff->id,
        'assigned_at' => now()->subDay(),
    ]))->forceFill(['status' => VendorRequestStatus::Pending])->save();

    (new QuotationOffer([
        'quotation_id' => $quotation->id,
        'customer_id' => $quotation->customer_id,
        'revision' => 1,
        'number' => $quotation->code.'-R1',
        'valid_until' => today()->addDay(),
    ]))->forceFill(['status' => OfferStatus::Sent])->save();

    QuotationFollowUp::query()->create([
        'quotation_id' => $quotation->id,
        'owner_id' => $staff->id,
        'due_at' => now()->subMinutes(10),
        'channel' => 'call',
    ]);

    $scan = ModerationScan::query()->create([
        'scannable_type' => $vendor->getMorphClass(),
        'scannable_id' => $vendor->id,
        'scanner' => 'upload',
        'status' => ScanStatus::Completed,
        'outcome' => 'flagged',
        'findings' => [],
    ]);

    Livewire::test(OperationsOverview::class)
        ->assertSee('Quotation funnel')
        ->assertSee('Pending Loom Co')
        ->assertSee($quotation->code)
        ->assertSee($quotation->code.'-R1')
        ->assertSee('Scan #'.$scan->id);

    actAsPanelStaff('staff_catalog');
    Livewire::test(OperationsOverview::class)
        ->assertSee('Pending Loom Co')
        ->assertSee('Scan #'.$scan->id)
        ->assertDontSee('Quotation funnel')
        ->assertDontSee('Spam review');
});

it('refuses publishing banners with unresolved or flagged images and publishes clean images', function () {
    Storage::fake('quarantine');
    Storage::fake('local');
    Storage::fake('public');
    Queue::fake();

    actAsPanelStaff('staff_admin');

    $banner = Banner::query()->create([
        'title' => 'Festive Sourcing',
        'image_path' => '',
        'is_active' => false,
    ]);

    $pendingImage = sys_get_temp_dir().'/banner-'.bin2hex(random_bytes(6)).'.png';
    $gd = imagecreatetruecolor(120, 60);
    imagefill($gd, 0, 0, imagecolorallocate($gd, 220, 38, 38));
    imagepng($gd, $pendingImage);
    imagedestroy($gd);

    try {
        $media = app(QuarantineUploads::class)->store($banner, new UploadedFile($pendingImage, 'banner.png', test: true), 'desktop');
    } finally {
        @unlink($pendingImage);
    }

    Livewire::test(ListBanners::class)
        ->callAction(TestAction::make('publish')->table($banner))
        ->assertHasErrors();
    expect($banner->fresh()->is_active)->toBeFalse();

    $scan = ModerationScan::query()->where('scannable_id', $media->id)->firstOrFail();
    (new ScanUpload((int) $scan->id))->handle(app(ModerationPipeline::class));

    $media->refresh();
    expect($media->moderation_status)->toBe(ModerationStatus::Clean);

    Livewire::test(ListBanners::class)
        ->callAction(TestAction::make('publish')->table($banner))
        ->assertHasNoActionErrors();

    $banner->refresh();
    expect($banner->is_active)->toBeTrue()
        ->and($banner->image_path)->toStartWith('banners/')->toEndWith('.webp');
    Storage::disk('public')->assertExists($banner->image_path);
});

it('allows clearing flagged uploads from the moderation queue', function () {
    Storage::fake('local');
    actAsPanelStaff('staff_catalog');

    $vendor = Vendor::factory()->create();
    $media = $vendor->addMediaFromString('placeholder')->usingFileName('spec.pdf')->toMediaCollection('documents', 'local');
    $media->forceFill(['moderation_status' => ModerationStatus::Flagged])->save();

    $scan = ModerationScan::query()->create([
        'scannable_type' => $media->getMorphClass(),
        'scannable_id' => $media->getKey(),
        'scanner' => 'upload',
        'status' => ScanStatus::Completed,
        'outcome' => 'flagged',
        'findings' => [['kind' => 'email', 'match' => 'sales@example.test', 'requires_review' => false, 'page' => 1]],
    ]);

    Livewire::test(ListModerationScans::class)
        ->callAction(TestAction::make('review')->table($scan), data: [
            'decision' => ReviewDecision::Cleared->value,
            'reason' => 'False positive verified manually.',
        ])
        ->assertHasNoActionErrors();

    expect($media->fresh()->moderation_status)->toBe(ModerationStatus::Cleared)
        ->and(ModerationReview::query()->where('scan_id', $scan->id)->value('decision'))->toBe(ReviewDecision::Cleared);
});
