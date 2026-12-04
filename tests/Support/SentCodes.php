<?php

namespace Tests\Support;

use App\Notifications\EmailCode;
use Illuminate\Support\Facades\Notification;

/** Reads verification codes out of faked EmailCode notifications. */
final class SentCodes
{
    /** The most recent code emailed to $email, or null when none was sent. */
    public static function latestFor(string $email): ?string
    {
        $code = null;
        Notification::assertSentOnDemandTimes(EmailCode::class, self::countFor($email) ?: 1);
        foreach (Notification::sentNotifications() as $notifiables) {
            foreach ($notifiables as $notifications) {
                foreach ($notifications[EmailCode::class] ?? [] as $sent) {
                    $notifiable = $sent['notifiable'];
                    if (($notifiable->routes['mail'] ?? null) === $email) {
                        $lines = implode("\n", $sent['notification']->toMail($notifiable)->introLines);
                        $code = preg_match('/\*\*(\d{6})\*\*/', $lines, $match) === 1 ? $match[1] : null;
                    }
                }
            }
        }

        return $code;
    }

    public static function countFor(string $email): int
    {
        $count = 0;
        foreach (Notification::sentNotifications() as $notifiables) {
            foreach ($notifiables as $notifications) {
                foreach ($notifications[EmailCode::class] ?? [] as $sent) {
                    $count += ($sent['notifiable']->routes['mail'] ?? null) === $email ? 1 : 0;
                }
            }
        }

        return $count;
    }
}
