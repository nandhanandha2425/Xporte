<?php

namespace App\Domain\Security;

/** Outcome of sending or checking a one-time email code. */
enum OtpResult: string
{
    case Sent = 'sent';
    case TooSoon = 'too_soon';
    case TooManySends = 'too_many_sends';
    case Verified = 'verified';
    case Invalid = 'invalid';
    case Expired = 'expired';
    case Locked = 'locked';

    public function message(): string
    {
        return match ($this) {
            self::Sent => 'We have emailed you a 6-digit code.',
            self::TooSoon => 'Please wait for the resend countdown before asking for another code.',
            self::TooManySends => 'Too many codes requested. Please try again later.',
            self::Verified => 'Your email address is confirmed.',
            self::Invalid => 'That code is not correct.',
            self::Expired => 'That code has expired. Please ask for a new one.',
            self::Locked => 'Too many incorrect attempts. Please ask for a new code.',
        };
    }
}
