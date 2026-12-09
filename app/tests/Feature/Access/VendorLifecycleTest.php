<?php

use App\Auth\Roles;
use App\Domain\Accounts\RevealContact;
use App\Domain\Catalog\CatalogProjector;
use App\Domain\Vendors\VendorLifecycle;
use App\Enums\DbActor;
use App\Enums\UserStatus;
use App\Enums\VendorSource;
use App\Enums\VendorStatus;
use App\Enums\YoutubeVideoStatus;
use App\Filament\Admin\Resources\VendorResource\Pages\ListVendors;
use App\Filament\Vendor\Pages\CompanyProfile;
use App\Models\Activity;
use App\Models\Category;
use App\Models\User;
use App\Models\Vendor;
use App\Models\YoutubeVideo;
use App\Support\Database\DatabaseContext;
use App\Support\Database\Dialect;
use Filament\Actions\Testing\TestAction;
use Filament\Auth\Notifications\ResetPassword;
use Filament\Facades\Filament;
use Illuminate\Auth\Access\AuthorizationException;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Notification;
use Illuminate\Support\Facades\Queue;
use Illuminate\Validation\ValidationException;
use Livewire\Livewire;

uses(RefreshDatabase::class);

// These flows upload files and publish them, which requires the ClamAV/OCR pipeline in the container image.
// Shared hosting has no such pipeline: images are held for staff review instead (UPLOAD_MODERATION_PROFILE=shared),
// so the auto-clean path asserted here cannot occur there. Skipped rather than weakened.
beforeEach(function (): void {
    if (! Dialect::hasModerationTooling()) {
        $this->markTestSkipped('Requires the container moderation pipeline (ClamAV, Tesseract, zbar).');
    }
});

it('moves an applicant through submission, rejection, resubmission and approval', function () {
    $vendor = Vendor::factory()->status(VendorStatus::Draft)->create()->fresh();
    $applicant = User::factory()->vendor($vendor)->create()->fresh();
    $staff = User::factory()->staff(Roles::ADMIN)->create()->fresh();
    $lifecycle = app(VendorLifecycle::class);

    $lifecycle->submit($applicant, $vendor);
    $this->actingAs($applicant)->get('/vendor')->assertOk()->assertSee('Application status');
    $this->get('/vendor/profile')->assertRedirect('/vendor');

    $lifecycle->reject($staff, $vendor->fresh(), 'Please clarify the specification document.');
    expect($vendor->fresh()->status)->toBe(VendorStatus::Rejected);
    $lifecycle->submit($applicant, $vendor->fresh());
    $lifecycle->approve($staff, $vendor->fresh(), true);
    expect($vendor->fresh()->status)->toBe(VendorStatus::Approved)
        ->and($vendor->fresh()->isVerified())->toBeTrue();
});

it('creates an invitation account and sends it a vendor panel password link', function () {
    Notification::fake();
    $staff = User::factory()->staff(Roles::ADMIN)->create()->fresh();
    $vendor = Vendor::factory()->status(VendorStatus::Pending)->create([
        'source' => VendorSource::AdminCreated,
        'business_email' => 'supplier@example.test',
    ])->fresh();
    app(VendorLifecycle::class)->invite($staff, $vendor);

    $account = User::query()->where('email', 'supplier@example.test')->sole();
    expect($account->vendor_id)->toBe($vendor->id)
        ->and($account->status)->toBe(UserStatus::Active)
        ->and($account->password)->toBeNull();
    Notification::assertSentTo($account, ResetPassword::class, fn (ResetPassword $note): bool => str_contains($note->url, '/vendor/password-reset/reset'));
});

it('holds approved supplier public changes for review and saves private updates immediately', function () {
    $vendor = Vendor::factory()->create(['company_name' => 'Original Textiles'])->fresh();
    $owner = User::factory()->vendor($vendor)->create()->fresh();
    $staff = User::factory()->staff(Roles::ADMIN)->create()->fresh();
    $lifecycle = app(VendorLifecycle::class);
    $context = app(DatabaseContext::class);
    try {
        $context->forUser($owner);
        $lifecycle->editCompany($owner, $vendor, ['company_name' => 'Updated Textiles', 'business_email' => 'updated@example.test']);
        $vendor->refresh();
        expect($vendor->company_name)->toBe('Original Textiles')
            ->and($vendor->pending_changes['company_name'])->toBe('Updated Textiles')
            ->and($vendor->business_email)->toBe('updated@example.test');

        $context->forUser($staff);
        $lifecycle->reviewCompany($staff, $vendor, true);
        $vendor->refresh();
        expect($vendor->company_name)->toBe('Updated Textiles')->and($vendor->pending_changes)->toBeNull();
    } finally {
        $context->set(DbActor::System);
    }
});

it('keeps the approved supplier video and categories live until the staged changes are approved', function () {
    Queue::fake();
    $liveVideo = YoutubeVideo::query()->create([
        'video_id' => 'LIVEvideo01',
        'status' => YoutubeVideoStatus::Approved,
        'is_public' => true,
        'is_embeddable' => true,
    ]);
    $replacement = YoutubeVideo::query()->create([
        'video_id' => 'NEXTvideo02',
        'status' => YoutubeVideoStatus::Pending,
        'is_public' => true,
        'is_embeddable' => true,
    ]);
    $liveCategory = Category::factory()->create(['is_active' => true]);
    $newCategory = Category::factory()->create(['name' => 'Precision castings', 'is_active' => true]);
    $vendor = Vendor::factory()->create([
        'company_name' => 'Original Supplier',
        'description' => 'Existing company overview.',
        'youtube_video_id' => $liveVideo->video_id,
    ])->fresh();
    $vendor->categories()->attach($liveCategory);
    $owner = User::factory()->vendor($vendor)->create()->fresh();
    $staff = User::factory()->staff(Roles::ADMIN)->create()->fresh();
    $context = app(DatabaseContext::class);
    app(CatalogProjector::class)->syncVendor($vendor);

    $replacementUrl = 'https://www.youtube.com/watch?v='.$replacement->video_id;
    try {
        Filament::setCurrentPanel('admin');
        $this->actingAs($staff);
        $context->forUser($staff);
        Livewire::test(ListVendors::class)
            ->callAction(TestAction::make('checkVideo')->table($vendor), data: ['url' => $replacementUrl])
            ->assertHasNoActionErrors();
        expect($vendor->refresh()->youtube_video_id)->toBe($liveVideo->video_id)
            ->and($vendor->pending_changes['youtube_video_id'])->toBe($replacement->video_id);

        Filament::setCurrentPanel('vendor');
        $this->actingAs($owner);
        $context->forUser($owner);
        Livewire::test(CompanyProfile::class)
            ->assertSet('data.youtube_url', $replacementUrl)
            ->fillForm(['category_ids' => [$newCategory->id], 'description' => null])
            ->call('save')
            ->assertHasNoFormErrors();

        expect($vendor->refresh()->pending_changes)->toHaveKey('description', null);
        Livewire::test(CompanyProfile::class)
            ->assertSet('data.description', null)
            ->fillForm(['description' => 'Existing company overview.'])
            ->call('save')
            ->assertHasNoFormErrors();
        expect($vendor->refresh()->pending_changes)->not->toHaveKey('description')
            ->and($vendor->categories()->pluck('categories.id')->all())->toBe([$liveCategory->id])
            ->and(DB::table('catalog_vendors')->where('vendor_id', $vendor->id)->value('youtube_video_id'))->toBe($liveVideo->video_id);

        $this->actingAs($staff);
        $context->forUser($staff);
        $lifecycle = app(VendorLifecycle::class);
        expect(fn () => $lifecycle->reviewCompany($staff, $vendor, true))->toThrow(ValidationException::class);

        $replacement->update(['status' => YoutubeVideoStatus::Approved]);
        Filament::setCurrentPanel('admin');
        Livewire::test(ListVendors::class)
            ->mountAction(TestAction::make('reviewCompany')->table($vendor))
            ->assertMountedActionModalSee(['Precision castings', $replacementUrl]);
        $lifecycle->reviewCompany($staff, $vendor->refresh(), true);

        expect($vendor->refresh()->pending_changes)->toBeNull()
            ->and($vendor->youtube_video_id)->toBe($replacement->video_id)
            ->and($vendor->categories()->pluck('categories.id')->all())->toBe([$newCategory->id])
            ->and(DB::table('catalog_vendors')->where('vendor_id', $vendor->id)->value('youtube_video_id'))->toBe($replacement->video_id);
    } finally {
        $context->set(DbActor::System);
    }
});

it('removes the public catalog projection when a supplier is suspended', function () {
    $vendor = Vendor::factory()->create()->fresh();
    $owner = User::factory()->vendor($vendor)->create()->fresh();
    $staff = User::factory()->staff(Roles::ADMIN)->create()->fresh();
    DB::table('catalog_vendors')->insert(['vendor_id' => $vendor->id, 'slug' => $vendor->slug, 'display_name' => $vendor->company_name]);
    app(VendorLifecycle::class)->suspend($staff, $vendor, 'Application is under investigation.');

    expect(DB::table('catalog_vendors')->where('vendor_id', $vendor->id)->exists())->toBeFalse();
    $this->actingAs($owner)->get('/vendor')->assertForbidden();
});

it('requires the matching reveal permission and audits successful viewing without copying contact data into logs', function () {
    $vendor = Vendor::factory()->create(['business_email' => 'private-vendor@example.test']);
    $customer = User::factory()->create(['email' => 'private-buyer@example.test']);
    $support = User::factory()->staff(Roles::SUPPORT)->create()->fresh();
    $admin = User::factory()->staff(Roles::ADMIN)->create()->fresh();
    $reveal = app(RevealContact::class);

    expect(fn () => $reveal->vendor($support, $vendor))->toThrow(AuthorizationException::class)
        ->and(fn () => $reveal->customer($support, $customer))->toThrow(AuthorizationException::class)
        ->and(Activity::query()->where('event', 'contact_revealed')->count())->toBe(0);

    expect($reveal->vendor($admin, $vendor)['business_email'])->toBe($vendor->business_email)
        ->and($reveal->customer($admin, $customer)['email'])->toBe($customer->email);
    $entries = Activity::query()->where('event', 'contact_revealed')->get();
    expect($entries->count())->toBe(2)
        ->and($entries->pluck('causer_id')->all())->each->toBe($admin->id)
        ->and($entries->toJson())->not->toContain('private-vendor@example.test', 'private-buyer@example.test');
});
