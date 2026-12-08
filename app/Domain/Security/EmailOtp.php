<?php

namespace App\Domain\Security;

use App\Enums\OtpPurpose;
use App\Models\EmailOtp as EmailOtpRecord;
use App\Notifications\EmailCode;
use App\Settings\SecuritySettings;
use App\Support\Database\DatabaseContext;
use Illuminate\Database\Eloquent\Builder;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Notification;
use Illuminate\Support\Facades\RateLimiter;
use Illuminate\Support\Str;
use SensitiveParameter;

/**
 * One-time 6-digit email codes (docs/plan.md §8.3): valid for 10 minutes, 5 attempts per code, a new code at most
 * every 60 seconds and at most 3 codes per 15 minutes for the same address and purpose. Codes are stored only as a
 * keyed hash. The email_otps table is staff-only, so this service works in the system context.
 */
final class EmailOtp
{
    public function __construct(
        private readonly DatabaseContext $context,
        private readonly SecuritySettings $settings,
    ) {}

    public function send(string $email, OtpPurpose $purpose, ?Model $subject = null, ?string $ip = null): OtpResult
    {
        $email = Str::lower(trim($email));
        $ipLimitKey = $ip === null ? null : 'email-otp-send-ip:'.hash_hmac('sha256', $ip, $this->key('ip'));

        if ($ipLimitKey !== null && RateLimiter::increment($ipLimitKey, $this->settings->otp_send_window_seconds) > max(15, $this->settings->otp_sends * 5)) {
            return OtpResult::TooManySends;
        }

        return $this->context->asSystem(function () use ($email, $purpose, $subject, $ip) {
            $result = DB::transaction(function () use ($email, $purpose, $subject, $ip) {
                DB::selectOne('select pg_advisory_xact_lock(hashtextextended(?, 0))', [
                    'email-otp-send:'.$purpose->value.':'.hash('sha256', $email),
                ]);
                $now = now();
                $recent = $this->sends($email, $purpose)
                    ->where('last_sent_at', '>', $now->copy()->subSeconds($this->settings->otp_send_window_seconds))
                    ->latest('last_sent_at')->limit($this->settings->otp_sends)->get();

                if ($recent->first()?->last_sent_at->gt($now->copy()->subSeconds($this->settings->otp_resend_seconds))) {
                    return OtpResult::TooSoon;
                }
                if ($recent->count() >= $this->settings->otp_sends) {
                    return OtpResult::TooManySends;
                }

                $code = str_pad((string) random_int(0, 999_999), 6, '0', STR_PAD_LEFT);
                // Any earlier code for the same purpose stops working.
                $this->scope($email, $purpose, $subject)->whereNull('consumed_at')->update(['consumed_at' => $now]);

                EmailOtpRecord::query()->create([
                    'email' => $email,
                    'purpose' => $purpose,
                    'subject_type' => $subject?->getMorphClass(),
                    'subject_id' => $subject?->getKey(),
                    'code_hash' => $this->hash($email, $purpose, $code),
                    'expires_at' => $now->copy()->addMinutes($this->settings->otp_ttl_minutes),
                    'attempts' => 0,
                    'sends' => $recent->count() + 1,
                    'last_sent_at' => $now,
                    'ip_hash' => $ip === null ? null : hash_hmac('sha256', $ip, $this->key('ip')),
                ]);

                return $code;
            });

            if ($result instanceof OtpResult) {
                return $result;
            }

            Notification::route('mail', $email)->notify(new EmailCode($result, $purpose, $this->settings->otp_ttl_minutes));

            return OtpResult::Sent;
        });
    }

    public function verify(string $email, OtpPurpose $purpose, #[SensitiveParameter] string $code, ?Model $subject = null, ?string $ip = null): OtpResult
    {
        $email = Str::lower(trim($email));
        $code = preg_replace('/\D/', '', $code) ?? '';
        $ipLimitKey = $ip === null ? null : 'email-otp-verify-ip:'.hash_hmac('sha256', $ip, $this->key('ip'));

        if ($ipLimitKey !== null && RateLimiter::increment($ipLimitKey, $this->settings->otp_send_window_seconds) > max(30, $this->settings->otp_attempts * 6)) {
            return OtpResult::Locked;
        }

        return $this->context->asSystem(fn () => DB::transaction(function () use ($email, $purpose, $code, $subject) {
            $record = $this->scope($email, $purpose, $subject)
                ->whereNull('consumed_at')
                ->latest('id')
                ->lockForUpdate()
                ->first();

            if ($record === null) {
                return OtpResult::Expired;
            }
            if ($record->attempts >= $this->settings->otp_attempts) {
                return OtpResult::Locked;
            }
            if ($record->expires_at->isPast()) {
                return OtpResult::Expired;
            }

            if (strlen($code) !== 6 || ! hash_equals($record->code_hash, $this->hash($email, $purpose, $code))) {
                $record->forceFill(['attempts' => $record->attempts + 1])->save();

                return $record->attempts >= $this->settings->otp_attempts ? OtpResult::Locked : OtpResult::Invalid;
            }

            $record->forceFill(['consumed_at' => now()])->save();

            return OtpResult::Verified;
        }));

    }

    /** Seconds until another code may be requested, for the resend countdown. */
    public function secondsUntilResend(string $email, OtpPurpose $purpose): int
    {
        $current = $this->context->asSystem(fn () => $this->sends(Str::lower(trim($email)), $purpose)->latest('last_sent_at')->first());
        if ($current === null) {
            return 0;
        }

        return max(0, $this->settings->otp_resend_seconds - (int) $current->last_sent_at->diffInSeconds(now()));
    }

    /** @return Builder<EmailOtpRecord> */
    private function scope(string $email, OtpPurpose $purpose, ?Model $subject)
    {
        return $this->sends($email, $purpose)
            ->where('subject_type', $subject?->getMorphClass())
            ->where('subject_id', $subject?->getKey());
    }

    /** @return Builder<EmailOtpRecord> */
    private function sends(string $email, OtpPurpose $purpose): Builder
    {
        return EmailOtpRecord::query()->where('email', $email)->where('purpose', $purpose);
    }

    private function hash(string $email, OtpPurpose $purpose, string $code): string
    {
        return hash_hmac('sha256', $purpose->value.'|'.$email.'|'.$code, $this->key('email-otp'));
    }

    /** A purpose-specific key derived from the application key, so stored hashes cannot be reused elsewhere. */
    private function key(string $purpose): string
    {
        return hash_hmac('sha256', $purpose, (string) config('app.key'));
    }
}
