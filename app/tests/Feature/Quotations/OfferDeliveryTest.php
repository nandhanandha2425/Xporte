<?php

use App\Auth\Roles;
use App\Domain\Quotations\OfferBuilder;
use App\Domain\Quotations\OfferDecisions;
use App\Domain\Quotations\OfferDelivery;
use App\Enums\OfferStatus;
use App\Enums\QuotationStatus;
use App\Models\Media;
use App\Models\User;
use App\Models\Vendor;
use App\Settings\GeneralSettings;
use App\Settings\TaxSettings;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Support\Facades\Notification;
use Illuminate\Support\Facades\Storage;
use Illuminate\Support\Str;
use Illuminate\Validation\ValidationException;
use Symfony\Component\Process\Process;

require_once __DIR__.'/../../Support/QuotationOfferFixtures.php';

uses(RefreshDatabase::class);

beforeEach(function (): void {
    TaxSettings::fake([
        'registrations' => [['gstin' => '33ABCDE1234F1Z5', 'state_code' => '33', 'label' => 'Tamil Nadu']],
        'states' => ['33' => ['name' => 'Tamil Nadu', 'utgst' => false], '27' => ['name' => 'Maharashtra', 'utgst' => false]],
        'place_of_supply_strategy' => 'bill_to_state',
        'prices_include_gst' => false,
    ]);
    GeneralSettings::fake(['site_name' => 'Fixture Marketplace', 'legal_name' => 'Fixture Trading Company']);
    Storage::fake('local');
    Notification::fake();
});

it('renders and privately stores each sent revision once and exposes a limited authenticity check', function (): void {
    [$quote, $source] = quotationOfferSource();
    $staff = User::factory()->staff(Roles::ADMIN)->create();
    $buyer = $quote->customer()->firstOrFail();
    $header = [...quotationOfferHeader(), 'payment_terms' => 'Net terms on approval.'];
    $lines = [['response_line_id' => $source->id]];
    $draft = app(OfferBuilder::class)->saveDraft($staff, $quote, $header, $lines);
    $delivery = app(OfferDelivery::class);
    $key = (string) Str::uuid();
    $delivery->send($staff, $quote, $draft, $key);
    $delivery->send($staff, $quote, $draft, $key);
    $draft->refresh();
    $quote->refresh();

    expect($draft->status)->toBe(OfferStatus::Sent)
        ->and($quote->status)->toBe(QuotationStatus::QuoteSent)
        ->and(Media::query()->where('collection_name', 'offer_pdfs')->count())->toBe(1);
    $media = $draft->pdf()->firstOrFail();
    $path = Storage::disk('local')->path($media->getPathRelativeToRoot());
    expect(hash_file('sha256', $path))->toBe($draft->pdf_sha256);
    $text = (new Process(['pdftotext', '-layout', $path, '-']))->mustRun()->getOutput();
    expect($text)->toContain('Fixture Marketplace', $draft->number, 'Net terms on approval.', 'Page 1 of 1', '₹')
        ->not->toContain(Vendor::query()->findOrFail($source->vendor_id)->company_name);

    $urls = (new Process(['pdfinfo', '-url', $path]))->mustRun()->getOutput();
    expect(preg_match('~/q/verify/(qp1_[a-f0-9]{64})~', $urls, $matches))->toBe(1);
    $this->get('/q/verify/'.$matches[1])->assertOk()->assertSee($draft->number)->assertDontSee($buyer->email)
        ->assertHeader('Referrer-Policy', 'no-referrer');

    $route = '/q/'.$draft->number.'/pdf';
    $this->actingAs($buyer)->get($route)->assertOk()->assertHeader('Content-Type', 'application/pdf');
    $this->actingAs(User::factory()->create())->get($route)->assertNotFound();
    $this->actingAs(User::factory()->vendor(Vendor::factory()->create())->create())->get($route)->assertForbidden();

    app(OfferDecisions::class)->record($buyer, $quote, $draft, QuotationStatus::Negotiation, (string) Str::uuid());
    $next = app(OfferBuilder::class)->saveDraft($staff, $quote, [...$header, 'payment_terms' => 'Revised payment terms.'], $lines);
    $delivery->send($staff, $quote, $next, (string) Str::uuid());
    expect($next->refresh()->number)->toBe($quote->code.'-R2')
        ->and($draft->refresh()->status)->toBe(OfferStatus::Superseded)
        ->and(hash_file('sha256', $path))->toBe($draft->pdf_sha256);
    $this->get('/q/verify/'.$matches[1])->assertOk()->assertSee('Superseded');
});

it('refuses an expired sent offer and keeps competing decisions from being recorded', function (): void {
    [$quote, $source] = quotationOfferSource();
    $staff = User::factory()->staff(Roles::ADMIN)->create();
    $buyer = $quote->customer()->firstOrFail();
    $draft = app(OfferBuilder::class)->saveDraft($staff, $quote, quotationOfferHeader(), [['response_line_id' => $source->id]]);
    app(OfferDelivery::class)->send($staff, $quote, $draft, (string) Str::uuid());
    $draft->refresh();
    $quote->refresh();
    $decisions = app(OfferDecisions::class);
    $this->travelTo($draft->valid_until->copy()->addDay());
    expect(fn () => $decisions->record($buyer, $quote, $draft, QuotationStatus::Accepted, (string) Str::uuid()))->toThrow(ValidationException::class);
    $this->travelBack();

    $key = (string) Str::uuid();
    $decisions->record($buyer, $quote, $draft, QuotationStatus::Accepted, $key);
    $decisions->record($buyer, $quote, $draft, QuotationStatus::Accepted, $key);
    expect($draft->refresh()->status)->toBe(OfferStatus::Accepted)
        ->and($quote->statusHistory()->where('to_status', QuotationStatus::Accepted)->count())->toBe(1)
        ->and(fn () => $decisions->record($buyer, $quote, $draft, QuotationStatus::Rejected, (string) Str::uuid()))->toThrow(ValidationException::class);
});
