<?php

use App\Auth\Permissions;
use App\Auth\Roles;
use App\Domain\Quotations\GuestTracking;
use App\Domain\Quotations\OfferBuilder;
use App\Domain\Quotations\OfferDelivery;
use App\Domain\Quotations\QuotationReports;
use App\Domain\Quotations\QuotationWorkflow;
use App\Domain\Quotations\WorkspaceOperations;
use App\Enums\MessageChannel;
use App\Enums\ModerationStatus;
use App\Enums\QuotationSource;
use App\Enums\QuotationStatus;
use App\Filament\Admin\Pages\Reports;
use App\Filament\Vendor\Resources\QuotationBriefResource\Pages\ListQuotationBriefs;
use App\Filament\Vendor\Resources\QuotationBriefResource\Pages\ViewQuotationBrief;
use App\Models\Product;
use App\Models\QuotationMessage;
use App\Models\User;
use App\Models\Vendor;
use App\Notifications\QuotationOfferSent;
use App\Notifications\QuotationReceived;
use App\Notifications\QuotationReminder;
use App\Settings\GeneralSettings;
use App\Settings\TaxSettings;
use App\Support\Database\DatabaseContext;
use Filament\Facades\Filament;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Support\Facades\Notification;
use Illuminate\Support\Facades\Storage;
use Illuminate\Support\Str;
use Illuminate\Validation\ValidationException;
use Livewire\Livewire;
use Spatie\Permission\Models\Role;
use Symfony\Component\Process\Process;

require_once __DIR__.'/../../Support/QuotationOfferFixtures.php';

uses(RefreshDatabase::class);

function extractTrackingToken(string $url): string
{
    $token = Str::after($url, '#t=');
    expect($token)->not->toBeEmpty();

    return $token;
}

beforeEach(function (): void {
    TaxSettings::fake([
        'registrations' => [['gstin' => '33ABCDE1234F1Z5', 'state_code' => '33', 'label' => 'Tamil Nadu']],
    ]);
    GeneralSettings::fake(['site_name' => 'Privacy Check Marketplace', 'legal_name' => 'Privacy Check Legal Pvt Ltd']);
});

it('enforces the complete quotation status transition table and rejects disallowed jumps (QT-04)', function (): void {
    $workflow = app(QuotationWorkflow::class);

    $allowedMap = [
        QuotationStatus::PendingVerification->value => [QuotationStatus::New],
        QuotationStatus::New->value => [QuotationStatus::UnderReview, QuotationStatus::Cancelled],
        QuotationStatus::UnderReview->value => [QuotationStatus::AssignedToVendor, QuotationStatus::QuoteSent, QuotationStatus::Cancelled],
        QuotationStatus::AssignedToVendor->value => [QuotationStatus::VendorResponded, QuotationStatus::Cancelled],
        QuotationStatus::VendorResponded->value => [QuotationStatus::QuoteSent, QuotationStatus::Cancelled],
        QuotationStatus::QuoteSent->value => [QuotationStatus::Negotiation, QuotationStatus::Accepted, QuotationStatus::Rejected, QuotationStatus::Expired, QuotationStatus::Cancelled],
        QuotationStatus::Negotiation->value => [QuotationStatus::AssignedToVendor, QuotationStatus::QuoteSent, QuotationStatus::Expired, QuotationStatus::Cancelled],
        QuotationStatus::Accepted->value => [QuotationStatus::Completed, QuotationStatus::Cancelled],
        QuotationStatus::Rejected->value => [],
        QuotationStatus::Completed->value => [],
        QuotationStatus::Cancelled->value => [],
        QuotationStatus::Expired->value => [QuotationStatus::QuoteSent, QuotationStatus::Cancelled],
    ];

    foreach (QuotationStatus::cases() as $from) {
        foreach (QuotationStatus::cases() as $to) {
            expect($workflow->allows($from, $to))->toBe(in_array($to, $allowedMap[$from->value], true));
        }
    }

    $admin = User::factory()->staff(Roles::SUPER_ADMIN)->create();
    app(DatabaseContext::class)->forUser($admin);
    [$quotation] = quotationOfferSource(); // VendorResponded
    $quotation->forceFill(['status' => QuotationStatus::New])->save();

    expect(fn () => $workflow->transition($quotation->fresh(), QuotationStatus::Completed, $admin))
        ->toThrow(ValidationException::class);

    expect(fn () => $workflow->transition($quotation->fresh(), QuotationStatus::Accepted, $admin))
        ->toThrow(ValidationException::class);
});

it('handles guest quotation messaging via tracking session and enforces contact redaction (QT-10)', function (): void {
    Notification::fake();
    [$quotation, $source] = quotationOfferSource();
    $buyer = $quotation->customer;
    $buyer->forceFill(['is_guest' => true, 'password' => null])->save();
    $quotation->forceFill([
        'source' => QuotationSource::Guest,
        'verified_at' => $quotation->verified_at ?? now(),
    ])->save();

    $token = extractTrackingToken(app(GuestTracking::class)->issue($quotation));

    // Without session grant, posting to guest messages returns 404.
    $this->post('/track/messages', ['body' => 'Can you confirm calibration certificate?'])->assertNotFound();

    // Exchange tracking token into session grant.
    $this->postJson('/track/exchange', ['token' => $token])->assertOk();

    $this->post('/track/messages', ['body' => 'Clean message requesting ISO 9001 certificate.'])
        ->assertRedirect('/track#messages')
        ->assertSessionHas('quotation_message_status', 'Your message has been sent to the marketplace team.');

    $this->post('/track/messages', ['body' => 'Reach me at +91 9876543210 or buyer-direct@example.test'])
        ->assertRedirect('/track#messages')
        ->assertSessionHas('quotation_message_status', 'Your message is under review.');

    $messages = QuotationMessage::query()->where('quotation_id', $quotation->id)->orderBy('id')->get();
    expect($messages)->toHaveCount(2)
        ->and($messages[0]->channel)->toBe(MessageChannel::Customer)
        ->and($messages[0]->moderation_status)->toBe(ModerationStatus::Clean)
        ->and($messages[0]->sent_at)->not->toBeNull()
        ->and($messages[1]->moderation_status)->toBe(ModerationStatus::Flagged)
        ->and($messages[1]->sent_at)->toBeNull();

    // Guest sees clean messages and "Under review" indicator on /track.
    $this->get('/track')->assertOk()
        ->assertSee('Clean message requesting ISO 9001 certificate.')
        ->assertSee('Under review');

    // Admin relaying a clean customer message to the vendor strips lines containing vendor/customer contact details.
    $admin = User::factory()->staff(Roles::ADMIN)->create();
    app(DatabaseContext::class)->forUser($admin);
    $vendor = Vendor::query()->findOrFail($source->vendor_id);

    expect(fn () => app(WorkspaceOperations::class)->send(
        $admin,
        $quotation,
        MessageChannel::Vendor,
        'Single line contact '.$buyer->email,
        $source->response->request_id,
        $messages[0]->id,
    ))->toThrow(ValidationException::class);

    $relayed = app(WorkspaceOperations::class)->send(
        $admin,
        $quotation,
        MessageChannel::Vendor,
        "Buyer asks about ISO cert.\nBuyer email ".$buyer->email.' vendor phone '.$vendor->mobile,
        $source->response->request_id,
        $messages[0]->id,
    );

    expect($relayed->body)->not->toContain($buyer->email, (string) $vendor->mobile)
        ->toContain('Buyer asks about ISO cert.', '[Contact details removed]');

    // Revoking tracking links blocks further guest message posts.
    $this->post('/track/revoke')->assertRedirect('/track');
    $this->post('/track/messages', ['body' => 'After revoke'])->assertNotFound();
});

it('hides margin metrics from sales in Reports UI and CSV and escapes CSV formulas for admin (PC-05)', function (): void {
    Notification::fake();
    Storage::fake('local');

    [$quotation, $source] = quotationOfferSource();
    $admin = User::factory()->staff(Roles::ADMIN)->create();
    Role::findOrCreate('reports_analyst', 'web')->syncPermissions([Permissions::DASHBOARD_VIEW, Permissions::REPORTS_VIEW, Permissions::REPORTS_EXPORT]);
    $analyst = User::factory()->staff('reports_analyst')->create();
    $catalog = User::factory()->staff(Roles::CATALOG)->create();

    $vendor = Vendor::query()->findOrFail($source->vendor_id);
    $vendor->forceFill(['company_name' => "=cmd|'/C calc'!A0"])->save();
    Product::factory()->for($vendor)->published()->create();

    app(DatabaseContext::class)->forUser($admin);
    $draft = app(OfferBuilder::class)->saveDraft($admin, $quotation, quotationOfferHeader(), [['response_line_id' => $source->id]], []);
    app(OfferDelivery::class)->send($admin, $quotation->fresh(), $draft->fresh(), (string) Str::uuid());
    app(QuotationWorkflow::class)->transition($quotation->fresh(), QuotationStatus::Accepted, $admin);

    // Staff with reports access but no PRICING_VIEW_MARGIN sees metrics without margin/cost in UI or CSV.
    app(DatabaseContext::class)->forUser($analyst);
    expect(app(QuotationReports::class)->snapshot($analyst)['margin'])->toBeNull();

    Filament::setCurrentPanel('admin');
    test()->actingAs($analyst);
    Livewire::test(Reports::class)
        ->assertOk()
        ->assertDontSee('Supplier cost')
        ->assertDontSee('Margin');

    $analystCsv = Livewire::test(Reports::class)->callAction('exportCsv');
    $analystCsv->assertFileDownloaded();
    $analystBody = base64_decode((string) ($analystCsv->effects['download']['content'] ?? ''), true);
    expect($analystBody)->toBeString()->not->toContain('Margin', 'Supplier cost');

    // Catalog role lacks REPORTS_VIEW.
    test()->actingAs($catalog);
    app(DatabaseContext::class)->forUser($catalog);
    Livewire::test(Reports::class)->assertForbidden();

    // Admin sees margin and formula-injection supplier names are escaped with a leading apostrophe.
    test()->actingAs($admin);
    app(DatabaseContext::class)->forUser($admin);
    $adminReport = app(QuotationReports::class)->snapshot($admin);
    expect($adminReport['margin'])->not->toBeNull()
        ->and((float) $adminReport['margin']['cost'])->toBeGreaterThan(0);

    $adminCsv = Livewire::test(Reports::class)->callAction('exportCsv');
    $adminCsv->assertFileDownloaded();
    $csvContent = base64_decode((string) ($adminCsv->effects['download']['content'] ?? ''), true);
    expect($csvContent)
        ->toBeString()
        ->toContain('Margin', 'Supplier cost', "'=cmd|'/C calc'!A0")
        ->not->toMatch('/^=cmd/m');
});

it('isolates customer and vendor markers and internal notes across vendor views, emails, customer views, and PDFs (PV-05, PV-06, PV-07, PC-06, QT-09)', function (): void {
    Notification::fake();
    Storage::fake('local');

    [$quotation, $source] = quotationOfferSource();
    $customerMarker = 'CUST-SECRET-9981';
    $vendorMarker = 'VENDOR-SECRET-5542';
    $internalNoteMarker = 'INTERNAL-NOTE-ONLY-774';

    $buyer = $quotation->customer;
    $buyer->forceFill([
        'name' => $customerMarker,
        'email' => 'secret-buyer-9981@example.test',
        'phone' => '+919988776655',
    ])->save();

    $quotation->forceFill([
        'contact_name' => $customerMarker,
        'contact_company' => 'SecretBuyerCo',
        'contact_email' => 'secret-buyer-9981@example.test',
        'contact_phone' => '+919988776655',
        'contact_gstin' => '33AAAAA9981A1Z1',
    ])->save();

    $vendor = Vendor::query()->findOrFail($source->vendor_id);
    $vendor->forceFill([
        'company_name' => $vendorMarker,
        'business_email' => 'vendor-secret-5542@example.test',
        'mobile' => '+919112233445',
    ])->save();
    $vendorUser = User::factory()->vendor($vendor)->create(['email' => 'vendor-user-5542@example.test']);

    $source->forceFill(['unit_price' => '412.37'])->save();

    $admin = User::factory()->staff(Roles::ADMIN)->create();
    app(DatabaseContext::class)->forUser($admin);
    app(WorkspaceOperations::class)->addNote($admin, $quotation, $internalNoteMarker, isPinned: true);

    $header = quotationOfferHeader();
    $header['bill_to']['name'] = $customerMarker;
    $header['bill_to']['company_name'] = 'SecretBuyerCo';
    $draft = app(OfferBuilder::class)->saveDraft($admin, $quotation->fresh(), $header, [['response_line_id' => $source->id]], []);
    app(OfferDelivery::class)->send($admin, $quotation->fresh(), $draft->fresh(), (string) Str::uuid());
    $offer = $draft->fresh();

    // 1. Vendor panel views never expose customer markers or internal notes (PV-07, QT-09).
    $briefId = $source->response->request_id;
    Filament::setCurrentPanel('vendor');
    test()->actingAs($vendorUser);
    app(DatabaseContext::class)->forUser($vendorUser);

    $briefListHtml = Livewire::test(ListQuotationBriefs::class)->html();
    $briefViewHtml = Livewire::test(ViewQuotationBrief::class, ['record' => $briefId])->html();
    expect($briefListHtml.$briefViewHtml)
        ->not->toContain($customerMarker, 'secret-buyer-9981@example.test', '+919988776655', 'SecretBuyerCo', '33AAAAA9981A1Z1', $internalNoteMarker, $offer->number);

    // 2. Customer portal view & tracking view never expose vendor markers, vendor price, or internal notes (PV-05, QT-09).
    test()->actingAs($buyer);
    app(DatabaseContext::class)->forUser($buyer);
    $customerHtml = $this->get('/account/quotations/'.$quotation->code)->assertOk()->getContent();
    expect($customerHtml)->toContain($offer->number)
        ->not->toContain($vendorMarker, 'vendor-secret-5542@example.test', '412.37', $internalNoteMarker);

    // 3. Generated PDF exposes buyer company_name (our fix) and hides vendor markers, vendor price, and internal notes (PV-06, QT-09).
    $media = app(DatabaseContext::class)->asSystem(fn () => $offer->pdf()->firstOrFail());
    $pdfPath = Storage::disk('local')->path($media->getPathRelativeToRoot());
    $pdfText = (new Process(['pdftotext', '-layout', $pdfPath, '-']))->mustRun()->getOutput();
    expect($pdfText)->toContain('SecretBuyerCo', $offer->number)
        ->not->toContain($vendorMarker, 'vendor-secret-5542@example.test', '412.37', $internalNoteMarker);

    // 4. Customer emails (QuotationReceived, QuotationOfferSent, QuotationReminder) contain zero vendor identifiers or internal notes, and never use vendor/customer Reply-To.
    $mails = [
        (new QuotationReceived($quotation->code, route('storefront.quote.track'), null))->toMail($buyer),
        (new QuotationOfferSent($offer->number, $quotation->code, false))->toMail($buyer),
        (new QuotationReminder('Offer ready', 'Review offer '.$offer->number, route('storefront.quotations.show', $quotation->code)))->toMail($buyer),
    ];

    foreach ($mails as $mail) {
        $rendered = (string) $mail->render();
        $replyTos = collect($mail->replyTo)->flatten()->implode(' ');
        expect($rendered.$replyTos)
            ->not->toContain($vendorMarker, 'vendor-secret-5542@example.test', 'vendor-user-5542@example.test', '412.37', $internalNoteMarker);
    }
});
