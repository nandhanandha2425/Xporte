<?php

use App\Domain\Quotations\GuestTracking;
use App\Enums\OfferStatus;
use App\Enums\OtpPurpose;
use App\Enums\QuotationSource;
use App\Enums\QuotationStatus;
use App\Livewire\Storefront\Auth\ResetPassword;
use App\Logging\RedactQuotationTrackingTokens;
use App\Models\Quotation;
use App\Models\QuotationOffer;
use App\Models\QuotationTrackingToken;
use App\Models\User;
use App\Notifications\EmailCode;
use App\Notifications\QuotationTrackingRenewed;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Support\Facades\Notification;
use Illuminate\Support\Facades\Password;
use Illuminate\Support\Str;
use Livewire\Livewire;
use Monolog\Level;
use Monolog\LogRecord;

uses(RefreshDatabase::class);

function trackableQuotation(): Quotation
{
    $customer = User::factory()->guest()->create();

    return Quotation::factory()->for($customer, 'customer')->create([
        'contact_email' => $customer->email,
        'contact_phone' => '9993010060',
        'requirements' => 'Private fixture requirements',
        'source' => QuotationSource::Guest,
    ]);
}

function plaintextTrackingToken(string $url): string
{
    return Str::after($url, '#t=');
}

it('keeps the token in the fragment and gives a browser access to only one quotation (QT-14, AC-04)', function () {
    $quotation = trackableQuotation();
    $other = trackableQuotation();
    $tracking = app(GuestTracking::class);

    $url = $tracking->issue($quotation);
    $token = plaintextTrackingToken($url);
    $record = QuotationTrackingToken::query()->sole();
    expect($url)->toBe(rtrim((string) config('app.url'), '/').'/track#t='.$token)
        ->and($token)->toMatch('/\A'.GuestTracking::TOKEN_PATTERN.'\z/')
        ->and($record->token_hash)->toBe(hash('sha256', $token))
        ->and($record->toJson())->not->toContain($token);

    $landing = $this->get('/track')->assertOk()->assertHeader('Referrer-Policy', 'no-referrer')
        ->assertHeader('X-Robots-Tag', 'noindex, nofollow')
        ->assertDontSee($quotation->code)->assertDontSee($token);
    expect($landing->headers->get('Cache-Control'))->toContain('max-age=0', 'no-store', 'private');
    $this->postJson('/track/exchange?token='.$token)->assertUnprocessable();
    $this->postJson('/track/exchange', ['token' => substr($token, 0, -1)])->assertUnprocessable();
    $this->postJson('/track/exchange', ['token' => $token])->assertOk()
        ->assertExactJson(['url' => '/track'])
        ->assertDontSee($token);
    expect($record->fresh()->last_used_at)->not->toBeNull();

    $this->get('/track')->assertOk()->assertSee($quotation->code)
        ->assertDontSee($other->code)
        ->assertDontSee($quotation->contact_email)
        ->assertDontSee($quotation->contact_phone)
        ->assertDontSee($quotation->requirements)
        ->assertDontSee($token);
});

it('rejects foreign signed in customers and expired or replaced links (QT-14, AC-04)', function () {
    $quotation = trackableQuotation();
    $tracking = app(GuestTracking::class);
    $old = plaintextTrackingToken($tracking->issue($quotation));
    $current = plaintextTrackingToken($tracking->issue($quotation));

    expect($current)->not->toBe($old);
    $this->postJson('/track/exchange', ['token' => $old])->assertUnprocessable();
    $this->actingAs(User::factory()->create())->postJson('/track/exchange', ['token' => $current])->assertUnprocessable();

    auth()->guard()->logout();
    $this->postJson('/track/exchange', ['token' => $current])->assertOk();
    $this->travel(31)->days();
    $this->get('/track')->assertOk()->assertDontSee($quotation->code)->assertSessionMissing('quotation_tracking.grant');
    $this->postJson('/track/exchange', ['token' => $current])->assertUnprocessable();
});

it('revokes the link and any browser that already exchanged it (QT-14)', function () {
    $quotation = trackableQuotation();
    $token = plaintextTrackingToken(app(GuestTracking::class)->issue($quotation));
    $this->postJson('/track/exchange', ['token' => $token])->assertOk();
    $grant = session('quotation_tracking.grant');
    $this->post('/track/revoke')->assertRedirect('/track');

    $record = QuotationTrackingToken::query()->sole();
    expect($record->revoked_reason)->toBe('customer_revoked');
    $this->withSession(['quotation_tracking.grant' => $grant])
        ->get('/track')->assertOk()->assertDontSee($quotation->code);
    $this->postJson('/track/exchange', ['token' => $token])->assertUnprocessable();
});

it('revokes the guest tracking link when the buyer claims their account with a password (QT-14)', function () {
    $quotation = trackableQuotation();
    $buyer = $quotation->customer;
    $tracking = plaintextTrackingToken(app(GuestTracking::class)->issue($quotation));

    Livewire::withQueryParams(['email' => $buyer->email])
        ->test(ResetPassword::class, ['token' => Password::broker()->createToken($buyer)])
        ->set(['password' => 'GuestNewPassword84', 'password_confirmation' => 'GuestNewPassword84'])
        ->call('resetPassword')->assertHasNoErrors()->assertRedirectToRoute('login');

    expect(QuotationTrackingToken::query()->sole()->revoked_reason)->toBe('password_set');
    $this->postJson('/track/exchange', ['token' => $tracking])->assertUnprocessable();
});

it('emails a replacement only after the buyer verifies a fresh code (QT-14)', function () {
    Notification::fake();
    $quotation = trackableQuotation();
    $old = plaintextTrackingToken(app(GuestTracking::class)->issue($quotation));
    $this->post('/track/renew', ['code' => $quotation->code, 'email' => $quotation->contact_email])->assertRedirect('/track');
    $this->post('/track/renew/verify', ['verification_code' => '11111'])->assertRedirect('/track');
    Notification::assertSentTimes(QuotationTrackingRenewed::class, 0);

    $code = null;
    Notification::assertSentOnDemand(EmailCode::class, function (EmailCode $notification) use (&$code): bool {
        $code = (new ReflectionProperty(EmailCode::class, 'code'))->getValue($notification);

        return true;
    });
    $this->post('/track/renew/verify', ['verification_code' => $code])->assertRedirect('/track')
        ->assertSessionHas('tracking_status', 'Your new tracking link has been emailed to you.');

    Notification::assertSentOnDemand(QuotationTrackingRenewed::class, function (QuotationTrackingRenewed $notification) use ($old): bool {
        $url = $notification->toMail(new stdClass)->actionUrl;

        return is_string($url) && str_contains($url, '/track#t=') && ! str_contains($url, $old);
    });
    $this->postJson('/track/exchange', ['token' => $old])->assertUnprocessable();
});

it('scopes guest offer access and requires a code before recording the requested decision (QT-11)', function () {
    Notification::fake();
    $makeOffer = function (Quotation $quotation): QuotationOffer {
        $quotation->forceFill(['status' => QuotationStatus::QuoteSent])->save();
        $offer = $quotation->offers()->make([
            'customer_id' => $quotation->customer_id,
            'revision' => 1,
            'number' => $quotation->code.'-R1',
            'valid_until' => today()->addWeek(),
        ]);
        $offer->forceFill(['status' => OfferStatus::Sent, 'sent_at' => now()])->save();

        return $offer->refresh();
    };
    $quotation = trackableQuotation();
    $own = $makeOffer($quotation);
    $other = $makeOffer(trackableQuotation());
    $path = '/track/offers/'.$own->id.'/decision';
    $foreign = '/track/offers/'.$other->id;

    $this->post($path.'/send', ['decision' => 'rejected'])->assertNotFound();
    $this->get('/track/offers/'.$own->id.'/pdf')->assertNotFound();
    $token = plaintextTrackingToken(app(GuestTracking::class)->issue($quotation));
    $this->postJson('/track/exchange', ['token' => $token])->assertOk();
    $this->get('/track')->assertOk()->assertSee($own->number)->assertDontSee($other->number);
    $this->get($foreign.'/pdf')->assertNotFound();
    $this->post($foreign.'/decision/send', ['decision' => 'rejected'])->assertNotFound();

    $this->post($path.'/verify', ['verification_code' => '000000'])->assertRedirect('/track');
    $this->post($path.'/send', ['decision' => 'rejected'])->assertRedirect('/track');
    $this->post($path.'/send', ['decision' => 'accepted'])->assertRedirect('/track');
    expect($own->fresh()->status)->toBe(OfferStatus::Sent);

    $code = null;
    Notification::assertSentOnDemand(EmailCode::class, function (EmailCode $notification) use (&$code): bool {
        $purpose = (new ReflectionProperty(EmailCode::class, 'purpose'))->getValue($notification);
        if ($purpose !== OtpPurpose::OfferDecision) {
            return false;
        }
        $code = (new ReflectionProperty(EmailCode::class, 'code'))->getValue($notification);

        return true;
    });
    $this->post($path.'/verify', ['verification_code' => $code])->assertRedirect('/track')
        ->assertSessionHas('tracking_status', 'Your decision was recorded.');
    expect($own->fresh()->status)->toBe(OfferStatus::Rejected)
        ->and($other->fresh()->status)->toBe(OfferStatus::Sent)
        ->and($quotation->statusHistory()->count())->toBe(1);

    $this->post($path.'/verify', ['verification_code' => $code])->assertNotFound();
});

it('redacts tracking tokens in messages and nested log data (QT-14)', function () {
    $token = plaintextTrackingToken(app(GuestTracking::class)->issue(trackableQuotation()));
    $record = RedactQuotationTrackingTokens::redact(new LogRecord(
        new DateTimeImmutable,
        'test',
        Level::Info,
        'Tracked /track#t='.$token,
        ['new' => ['token' => $token]],
        ['url' => 'https://marketplace.test/track#t='.$token],
    ));

    expect(json_encode($record->toArray()))->not->toContain($token)
        ->and($record->context['new']['token'])->toBe('[redacted quotation tracking token]');
});
