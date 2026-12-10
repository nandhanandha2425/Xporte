<?php

use App\Domain\Security\SecureFiles;
use App\Enums\ModerationStatus;
use App\Enums\OfferStatus;
use App\Enums\VendorStatus;
use App\Models\Quotation;
use App\Models\QuotationOffer;
use App\Models\User;
use App\Models\Vendor;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Support\Facades\Storage;
use Livewire\Livewire;
use Symfony\Component\HttpFoundation\BinaryFileResponse;

uses(RefreshDatabase::class);

beforeEach(function (): void {
    // The test runner reuses PHP state that a fresh HTTP request would discard.
    Livewire::flushState();
    $this->withoutVite();
});

it('enforces a nonce-based policy on storefront and customer auth pages', function (string $path): void {
    $response = $this->get($path)
        ->assertOk()
        ->assertHeader('X-Content-Type-Options', 'nosniff')
        ->assertHeader('X-Frame-Options', 'DENY')
        ->assertHeader('Cross-Origin-Opener-Policy', 'same-origin')
        ->assertHeader('Permissions-Policy', 'camera=(), microphone=(), geolocation=(), payment=(), usb=()');

    $csp = (string) $response->headers->get('Content-Security-Policy');
    expect(preg_match("/'nonce-([a-zA-Z0-9]{40})'/", $csp, $matches))->toBe(1);
    $nonce = $matches[1];

    expect(explode('; ', $csp))->toContain(
        "default-src 'none'",
        "base-uri 'self'",
        "form-action 'self'",
        "frame-ancestors 'none'",
        "object-src 'none'",
        "script-src 'nonce-{$nonce}' 'strict-dynamic' 'self' https://challenges.cloudflare.com",
        "script-src-attr 'none'",
        "style-src 'self' 'nonce-{$nonce}'",
        "style-src-attr 'none'",
        "img-src 'self' data:",
        // Showroom videos are played from this site only: the home banner clip and suppliers' uploaded clips.
        "media-src 'self'",
        "connect-src 'self'",
        "font-src 'self'",
        'frame-src https://challenges.cloudflare.com https://www.youtube-nocookie.com',
    );
    expect($csp)->not->toContain("'unsafe-eval'", "'unsafe-inline'", 'blob:');
    if (in_array($path, ['/', '/products', '/request-quote'], true)) {
        $response->assertDontSee('data-livewire-style', false)->assertDontSee('data-update-uri', false);
    } else {
        $response->assertSee('<script nonce="'.$nonce.'" data-navigate-once>', false)
            ->assertSee('<style nonce="'.$nonce.'" data-livewire-style>', false);
    }
})->with(['/', '/products', '/request-quote', '/login', '/register', '/forgot-password', '/reset-password/example-token']);

it('uses a fresh nonce on each request and sends HSTS only over HTTPS', function (): void {
    $http = $this->get('http://localhost/')->assertOk()
        ->assertHeader('Referrer-Policy', 'strict-origin-when-cross-origin')
        ->assertHeaderMissing('Strict-Transport-Security');
    $https = $this->get('https://localhost/')->assertOk()
        ->assertHeader('Strict-Transport-Security', 'max-age=31536000; includeSubDomains');

    expect($https->headers->get('Content-Security-Policy'))
        ->not->toBe($http->headers->get('Content-Security-Policy'));
});

it('uses the CSP-safe verification countdown for signed-in buyers', function (): void {
    $buyer = User::factory()->unverified()->create();
    $response = $this->actingAs($buyer)->get('/verify-email')->assertOk()
        ->assertSee('x-data="verificationCountdown(', false);

    expect((string) $response->headers->get('Content-Security-Policy'))
        ->toContain("script-src-attr 'none'")
        ->not->toContain("'unsafe-eval'", "'unsafe-inline'");
});

it('serves the CSP-safe Livewire bundle requested by the storefront and the standard bundle used by the panels', function (): void {
    $page = $this->get('/login')->assertOk();
    expect(preg_match('~<script src="([^"]+/livewire(?:\.min)?\.js\?id=[^"]+-csp)"~', (string) $page->getContent(), $matches))->toBe(1);

    $cspUrl = $matches[1];
    $csp = $this->get($cspUrl)->assertOk()->baseResponse;
    $standard = $this->get(substr($cspUrl, 0, -4))->assertOk()->baseResponse;

    expect($csp)->toBeInstanceOf(BinaryFileResponse::class)
        ->and($standard)->toBeInstanceOf(BinaryFileResponse::class);
    assert($csp instanceof BinaryFileResponse && $standard instanceof BinaryFileResponse);

    $extension = config('app.debug') ? '.js' : '.min.js';
    expect($csp->getFile()->getFilename())->toBe('livewire.csp'.$extension)
        ->and($standard->getFile()->getFilename())->toBe('livewire'.$extension);
});

it('preserves the tracking page policy and referrer protection', function (): void {
    $this->get('/track')->assertOk()
        ->assertHeader('Content-Security-Policy', "default-src 'none'; script-src 'self'; style-src 'self'; font-src 'self'; connect-src 'self'; base-uri 'none'; form-action 'self'; frame-ancestors 'none'")
        ->assertHeader('Referrer-Policy', 'no-referrer');
});

it('preserves the sandboxed policy on an offer PDF download', function (): void {
    Storage::fake('local');
    $buyer = User::factory()->create();
    $quotation = Quotation::factory()->for($buyer, 'customer')->create();
    $offer = QuotationOffer::query()->create([
        'quotation_id' => $quotation->id,
        'customer_id' => $buyer->id,
        'number' => $quotation->code.'-R1',
        'revision' => 1,
    ]);
    $pdf = '%PDF-1.4 fixture';
    $media = $offer->addMediaFromString($pdf)->usingFileName($offer->number.'.pdf')
        ->withProperties(['moderation_status' => ModerationStatus::Clean])->toMediaCollection('offer_pdfs', 'local');
    $offer->forceFill([
        'status' => OfferStatus::Sent,
        'sent_at' => now(),
        'pdf_media_id' => $media->id,
        'pdf_sha256' => hash('sha256', $pdf),
    ])->save();

    $this->actingAs($buyer)->get('/q/'.$offer->number.'/pdf')
        ->assertOk()
        ->assertHeader('Content-Type', 'application/pdf')
        ->assertHeader('Content-Security-Policy', "default-src 'none'; img-src 'self'; style-src 'unsafe-inline'; sandbox")
        ->assertHeader('Referrer-Policy', 'no-referrer');
});

it('preserves the sandboxed policy on a signed private file', function (): void {
    Storage::fake('local');
    $vendor = Vendor::factory()->status(VendorStatus::Approved)->create();
    $owner = User::factory()->vendor($vendor)->create();
    $media = $vendor->addMediaFromString('%PDF-1.4 fixture')->usingFileName('business-document.pdf')
        ->withProperties(['moderation_status' => ModerationStatus::Clean])->toMediaCollection('documents', 'local');

    $this->actingAs($owner)->get(app(SecureFiles::class)->temporaryUrl($media, $owner))
        ->assertOk()
        ->assertHeader('Content-Security-Policy', "default-src 'none'; img-src 'self'; style-src 'unsafe-inline'; sandbox")
        ->assertHeader('Referrer-Policy', 'no-referrer');
});

it('limits Filament compatibility allowances to the panel responses', function (string $path): void {
    $redirect = $this->get($path)->assertRedirect($path.'/login');
    $login = $this->get($path.'/login')->assertOk()->assertHeader('X-Frame-Options', 'DENY');

    $redirect->assertHeader('Content-Security-Policy', "default-src 'none'; base-uri 'self'; form-action 'self'; frame-ancestors 'none'; object-src 'none'");
    $csp = (string) $login->headers->get('Content-Security-Policy');
    expect(preg_match("/'nonce-([a-zA-Z0-9]{40})'/", $csp, $matches))->toBe(1);
    expect(explode('; ', $csp))->toContain(
        "default-src 'none'",
        "script-src 'nonce-{$matches[1]}' 'strict-dynamic' 'self' 'unsafe-eval'",
        "style-src 'self' 'unsafe-inline'",
        "img-src 'self' data: blob:",
        "media-src 'self' blob:",
        "frame-ancestors 'none'",
        "frame-src 'none'",
    );
    expect($csp)->not->toContain('challenges.cloudflare.com', 'youtube-nocookie.com');
    preg_match_all('/<script\b[^>]*>/i', (string) $login->getContent(), $scripts);
    expect($scripts[0])->not->toBeEmpty()->each->toContain('nonce="'.$matches[1].'"');
})->with(['/admin', '/vendor']);
