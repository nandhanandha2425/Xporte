<?php

namespace App\Logging;

use App\Domain\Quotations\GuestTracking;
use App\Domain\Quotations\OfferDelivery;
use Illuminate\Log\Logger;
use Monolog\Logger as MonologLogger;
use Monolog\LogRecord;
use Throwable;

final class RedactQuotationTrackingTokens
{
    public function __invoke(Logger $logger): void
    {
        $monolog = $logger->getLogger();
        if ($monolog instanceof MonologLogger) {
            $monolog->pushProcessor(self::redact(...));
        }
    }

    public static function redact(LogRecord $record): LogRecord
    {
        return $record->with(
            message: self::removeToken($record->message),
            context: self::redactArray($record->context),
            extra: self::redactArray($record->extra),
        );
    }

    private static function removeToken(string $value): string
    {
        return preg_replace(
            ['/'.GuestTracking::TOKEN_PATTERN.'/', '/'.OfferDelivery::VERIFICATION_PATTERN.'/'],
            ['[redacted quotation tracking token]', '[redacted quotation verification token]'],
            $value,
        ) ?? $value;
    }

    /**
     * @param  array<array-key, mixed>  $values
     * @return array<array-key, mixed>
     */
    private static function redactArray(array $values): array
    {
        $redacted = [];
        foreach ($values as $key => $value) {
            if ($value instanceof Throwable && self::removeToken((string) $value) !== (string) $value) {
                $value = self::removeToken((string) $value);
            }
            $redacted[is_string($key) ? self::removeToken($key) : $key] = match (true) {
                is_string($value) => self::removeToken($value),
                is_array($value) => self::redactArray($value),
                default => $value,
            };
        }

        return $redacted;
    }
}
