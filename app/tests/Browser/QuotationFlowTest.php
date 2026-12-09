<?php

use App\Auth\Roles;
use App\Domain\Catalog\CatalogProjector;
use App\Domain\Quotations\GuestTracking;
use App\Domain\Quotations\OfferBuilder;
use App\Domain\Quotations\OfferDelivery;
use App\Enums\OfferingType;
use App\Enums\QuotationSource;
use App\Models\Category;
use App\Models\Product;
use App\Models\ProductOffering;
use App\Models\Quotation;
use App\Models\User;
use App\Models\Vendor;
use App\Settings\GeneralSettings;
use App\Settings\TaxSettings;
use App\Support\Database\DatabaseContext;
use Illuminate\Support\Facades\Http;
use Illuminate\Support\Facades\Notification;
use Illuminate\Support\Facades\Storage;
use Illuminate\Support\Str;
use Tests\Concerns\RefreshDatabaseWithCatalog;
use Tests\Support\SentCodes;

require_once __DIR__.'/../Support/QuotationOfferFixtures.php';

uses(RefreshDatabaseWithCatalog::class)->group('browser');

function seedBrowserCatalogProduct(): void
{
    app(DatabaseContext::class)->asSystem(function (): void {
        $category = Category::factory()->create(['name' => 'Packaging', 'slug' => 'packaging', 'is_featured' => true]);
        $vendor = Vendor::factory()->verified()->create(['company_name' => 'Apex Boxes', 'slug' => 'apex-boxes']);
        $vendor->categories()->attach($category);

        $product = Product::factory()->published()->create([
            'vendor_id' => $vendor->id,
            'slug' => 'browser-corrugated-box',
            'is_featured' => true,
        ]);
        $revision = $product->liveRevision()->firstOrFail();
        $revision->update(['name' => 'Browser Corrugated Box', 'category_id' => $category->id]);
        ProductOffering::factory()->for($revision, 'revision')->create([
            'vendor_id' => $vendor->id,
            'offering_type' => OfferingType::WhiteLabeling,
            'moq' => 100,
        ]);

        app(CatalogProjector::class)->syncProduct($product);
    });
}

it('completes keyboard-driven guest quote submission and email OTP verification across desktop dialog and mobile sheet (UX-03, UX-04)', function (int $width, int $height, string $trigger, bool $fullscreen, string $email): void {
    Notification::fake();
    Http::fake(['https://challenges.cloudflare.com/turnstile/v0/siteverify' => Http::response(['success' => true])]);
    seedBrowserCatalogProduct();

    $page = visit('/products/browser-corrugated-box?offering=white_labeling')->resize($width, $height);
    $page->script(<<<'JS'
        window.turnstile = {
            ready(cb) { cb(); },
            render(container, opts) {
                const input = document.createElement('input');
                input.type = 'hidden';
                input.name = (opts && opts['response-field-name']) || 'challenge';
                input.value = 'browser-test-turnstile-token';
                container.append(input);
                return 'stub-widget';
            },
            reset() {},
            remove() {},
        };
        JS);

    // Open the dialog/sheet via keyboard Enter (matching desktop modal vs mobile fullscreen sheet).
    $page->keys($trigger, 'Enter')
        ->waitForText('Get a quotation')
        ->assertVisible('#storefront-quote-dialog')
        ->assertScript("document.documentElement.clientWidth <= {$width}")
        ->assertScript('Math.round(document.querySelector("#storefront-quote-dialog").getBoundingClientRect().width) === window.innerWidth', $fullscreen)
        ->assertNoAccessibilityIssues()
        ->assertNoJavaScriptErrors();

    // Wait >2s so QuotationSpamGuard's timing threshold admits the submission realistically.
    $page->wait(2.5)
        ->fill('#quote-dialog-quantity', '120')
        ->select('#quote-dialog-destination', '33')
        ->fill('#quote-dialog-specifications', 'Custom printed double-wall cartons.')
        ->fill('#quote-dialog-name', 'Meera Buyer')
        ->fill('#quote-dialog-email', $email)
        ->fill('#quote-dialog-phone', '9876543210')
        ->press('Continue to verification')
        ->waitForText('Check your email')
        ->assertNoAccessibilityIssues()
        ->assertScript('document.activeElement?.hasAttribute("data-quote-step-heading")', true);

    $code = SentCodes::latestFor($email);
    expect($code)->toBeString()->not->toBeEmpty();

    $page->fill('#quote-dialog-code', (string) $code)
        ->press('Verify and submit')
        ->waitForText('Quotation request received')
        ->assertNoAccessibilityIssues()
        ->assertScript('document.activeElement?.hasAttribute("data-quote-step-heading")', true)
        ->assertScript('document.documentElement.scrollWidth <= document.documentElement.clientWidth', true);

    expect(Quotation::query()->where('contact_email', $email)->value('code'))->toStartWith('QT-');
})->with([
    'desktop dialog' => [1440, 900, '#ordering [data-quote-trigger]', false, 'browser-desktop@example.test'],
    'mobile sheet' => [390, 844, '[aria-label="Request a quotation"] [data-quote-trigger]', true, 'browser-mobile@example.test'],
]);

it('exchanges a fragment tracking link, strips the URL token, sends a guest message, and stays accessible on desktop and mobile (QT-10, QT-14, UX-04)', function (int $width, int $height): void {
    Notification::fake();
    Storage::fake('local');
    TaxSettings::fake([
        'registrations' => [['gstin' => '33ABCDE1234F1Z5', 'state_code' => '33', 'label' => 'Tamil Nadu']],
    ]);
    GeneralSettings::fake(['site_name' => 'Browser Marketplace', 'legal_name' => 'Browser Marketplace Pvt Ltd']);

    $trackingUrl = null;
    $offerNumber = null;
    $quotationCode = null;

    app(DatabaseContext::class)->asSystem(function () use (&$trackingUrl, &$offerNumber, &$quotationCode): void {
        [$quotation, $source] = quotationOfferSource();
        $buyer = $quotation->customer;
        $buyer->forceFill(['is_guest' => true, 'password' => null])->save();
        $quotation->forceFill([
            'source' => QuotationSource::Guest,
            'verified_at' => $quotation->verified_at ?? now(),
        ])->save();

        $admin = User::factory()->staff(Roles::ADMIN)->create();
        app(DatabaseContext::class)->forUser($admin);
        $draft = app(OfferBuilder::class)->saveDraft($admin, $quotation, quotationOfferHeader(), [['response_line_id' => $source->id]], []);
        $quotation->refresh();
        $draft->refresh();
        app(OfferDelivery::class)->send($admin, $quotation, $draft, (string) Str::uuid());

        $trackingUrl = app(GuestTracking::class)->issue($quotation);
        $offerNumber = $draft->number;
        $quotationCode = $quotation->code;
    });

    $hash = '#t='.Str::after((string) $trackingUrl, '#t=');

    // Navigate from home so LaravelHttpServer does not strip the URI fragment before Playwright sees it.
    $page = visit('/')->resize($width, $height);
    $page->script("window.location.assign('/track{$hash}')");

    $page->waitForText((string) $quotationCode)
        ->assertSee((string) $offerNumber)
        ->assertSee('Messages with the marketplace team')
        ->assertScript('window.location.hash', '')
        ->assertScript('document.documentElement.scrollWidth <= document.documentElement.clientWidth', true)
        ->assertNoAccessibilityIssues()
        ->assertNoJavaScriptErrors();

    $page->fill('#quotation-message', 'Please confirm dispatch readiness from Chennai.')
        ->press('Send message')
        ->waitForText('Please confirm dispatch readiness from Chennai.')
        ->assertNoAccessibilityIssues()
        ->assertScript('document.documentElement.scrollWidth <= document.documentElement.clientWidth', true);
})->with([
    'desktop' => [1440, 900],
    'mobile' => [390, 844],
]);
