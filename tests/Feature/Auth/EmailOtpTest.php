<?php

use App\Domain\Security\EmailOtp;
use App\Domain\Security\OtpResult;
use App\Enums\OtpPurpose;
use App\Notifications\EmailCode;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Notification;
use Tests\Support\SentCodes;

/* Email verification codes (docs/plan.md §8.3): 6 digits, 10 minutes, 5 attempts, resend after 60 s, 3 per 15 min. */

uses(RefreshDatabase::class);

beforeEach(function () {
    Notification::fake();
    $this->otp = app(EmailOtp::class);
    $this->email = 'buyer@example.com';
});

it('emails a 6-digit code without putting it in the subject, and stores only a keyed hash', function () {
    expect($this->otp->send('Buyer@Example.com ', OtpPurpose::EmailVerification, ip: '203.0.113.9'))->toBe(OtpResult::Sent);

    $code = SentCodes::latestFor($this->email);
    expect($code)->toMatch('/^\d{6}$/');

    Notification::assertSentOnDemand(EmailCode::class, fn (EmailCode $notification, array $channels, object $notifiable) => ! str_contains((string) $notification->toMail($notifiable)->subject, (string) $code));

    $row = DB::table('email_otps')->first();
    expect($row->email)->toBe($this->email)
        ->and($row->code_hash)->toHaveLength(64)->not->toContain((string) $code)
        ->and($row->ip_hash)->toHaveLength(64)->not->toBe('203.0.113.9');
});

it('accepts the code once, with or without spaces', function () {
    $this->otp->send($this->email, OtpPurpose::EmailVerification);
    $code = (string) SentCodes::latestFor($this->email);
    $spaced = substr($code, 0, 3).' '.substr($code, 3);

    expect($this->otp->verify($this->email, OtpPurpose::EmailVerification, $spaced))->toBe(OtpResult::Verified)
        ->and($this->otp->verify($this->email, OtpPurpose::EmailVerification, $code))->toBe(OtpResult::Expired)
        ->and($this->otp->send($this->email, OtpPurpose::EmailVerification))->toBe(OtpResult::TooSoon);
});

it('keeps codes for different purposes apart', function () {
    $this->otp->send($this->email, OtpPurpose::EmailVerification);
    $code = (string) SentCodes::latestFor($this->email);

    expect($this->otp->verify($this->email, OtpPurpose::QuotationVerification, $code))->toBe(OtpResult::Expired)
        ->and($this->otp->verify($this->email, OtpPurpose::EmailVerification, $code))->toBe(OtpResult::Verified);
});

it('waits 60 seconds between sends, and a new code replaces the old one', function () {
    $this->otp->send($this->email, OtpPurpose::EmailVerification);
    $first = (string) SentCodes::latestFor($this->email);

    expect($this->otp->send($this->email, OtpPurpose::EmailVerification))->toBe(OtpResult::TooSoon)
        ->and($this->otp->secondsUntilResend($this->email, OtpPurpose::EmailVerification))->toBeGreaterThan(0)->toBeLessThanOrEqual(60);

    $this->travel(61)->seconds();
    expect($this->otp->secondsUntilResend($this->email, OtpPurpose::EmailVerification))->toBe(0)
        ->and($this->otp->send($this->email, OtpPurpose::EmailVerification))->toBe(OtpResult::Sent);
    $second = (string) SentCodes::latestFor($this->email);

    if ($first !== $second) {
        expect($this->otp->verify($this->email, OtpPurpose::EmailVerification, $first))->toBe(OtpResult::Invalid);
    }
    expect($this->otp->verify($this->email, OtpPurpose::EmailVerification, $second))->toBe(OtpResult::Verified);
});

it('sends at most 3 codes in 15 minutes', function () {
    foreach (range(1, 3) as $send) {
        expect($this->otp->send($this->email, OtpPurpose::EmailVerification))->toBe(OtpResult::Sent);
        $this->travel(61)->seconds();
    }

    expect($this->otp->send($this->email, OtpPurpose::EmailVerification))->toBe(OtpResult::TooManySends)
        ->and(SentCodes::countFor($this->email))->toBe(3);

    $this->travel(15)->minutes();
    expect($this->otp->send($this->email, OtpPurpose::EmailVerification))->toBe(OtpResult::Sent);
});

it('locks the code after 5 wrong attempts, even for the right code', function () {
    $this->otp->send($this->email, OtpPurpose::EmailVerification);
    $code = (string) SentCodes::latestFor($this->email);
    $wrong = $code === '000000' ? '111111' : '000000';

    foreach (range(1, 4) as $attempt) {
        expect($this->otp->verify($this->email, OtpPurpose::EmailVerification, $wrong))->toBe(OtpResult::Invalid);
    }
    expect($this->otp->verify($this->email, OtpPurpose::EmailVerification, $wrong))->toBe(OtpResult::Locked)
        ->and($this->otp->verify($this->email, OtpPurpose::EmailVerification, $code))->toBe(OtpResult::Locked);
});

it('expires the code after 10 minutes', function () {
    $this->otp->send($this->email, OtpPurpose::EmailVerification);
    $code = (string) SentCodes::latestFor($this->email);

    $this->travel(10)->minutes();
    $this->travel(1)->seconds();

    expect($this->otp->verify($this->email, OtpPurpose::EmailVerification, $code))->toBe(OtpResult::Expired);
});

it('counts a malformed code as a failed attempt', function () {
    $this->otp->send($this->email, OtpPurpose::EmailVerification);

    expect($this->otp->verify($this->email, OtpPurpose::EmailVerification, '12345'))->toBe(OtpResult::Invalid)
        ->and(DB::table('email_otps')->value('attempts'))->toBe(1);
});

it('throttles otp sends and failed verification attempts per IP address', function () {
    foreach (range(1, 15) as $index) {
        expect($this->otp->send("buyer{$index}@example.test", OtpPurpose::EmailVerification, ip: '203.0.113.42'))
            ->toBe(OtpResult::Sent);
    }

    expect($this->otp->send('buyer16@example.test', OtpPurpose::EmailVerification, ip: '203.0.113.42'))
        ->toBe(OtpResult::TooManySends);

    $this->otp->send($this->email, OtpPurpose::EmailVerification);

    foreach (range(1, 30) as $index) {
        $result = $this->otp->verify("other{$index}@example.test", OtpPurpose::EmailVerification, '000000', ip: '198.51.100.9');
        expect($result)->toBe(OtpResult::Expired);
    }

    expect($this->otp->verify($this->email, OtpPurpose::EmailVerification, '000000', ip: '198.51.100.9'))
        ->toBe(OtpResult::Locked);
});
