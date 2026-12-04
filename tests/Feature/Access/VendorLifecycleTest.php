<?php

use App\Auth\Roles;
use App\Domain\Accounts\RevealContact;
use App\Domain\Vendors\VendorLifecycle;
use App\Enums\DbActor;
use App\Enums\UserStatus;
use App\Enums\VendorSource;
use App\Enums\VendorStatus;
use App\Models\Activity;
use App\Models\User;
use App\Models\Vendor;
use App\Support\Database\DatabaseContext;
use Filament\Auth\Notifications\ResetPassword;
use Illuminate\Auth\Access\AuthorizationException;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Notification;

uses(RefreshDatabase::class);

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
