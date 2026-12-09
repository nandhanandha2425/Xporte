<?php

namespace App\Domain\Moderation;

use IntlChar;
use Normalizer;

final class ContactInfoDetector
{
    /** @return list<array{kind: string, match: string, requires_review: bool}> */
    public function detect(string $value): array
    {
        $value = Normalizer::normalize($value, Normalizer::FORM_KC) ?: $value;
        $value = (string) preg_replace('/\p{Cf}+/u', '', $value);
        $value = (string) preg_replace_callback('/\p{Nd}/u', fn (array $digit): string => (string) IntlChar::digit($digit[0]), $value);
        $addresses = $this->replaceSpokenAddressSeparators($value);
        $numbers = $this->normaliseSpokenDigits($value);

        $findings = [];
        $patterns = [
            'email' => '/[a-z0-9._%+\-]+@[a-z0-9\-]+(?:\.[a-z0-9\-]+)*\.[a-z]{2,24}\b/iu',
            'payment_id' => '/\b[a-z0-9][a-z0-9.\-]{1,}@(upi|ybl|ibl|axl|apl|paytm|okaxis|oksbi|okhdfcbank|okicici|pthdfc|sbi|icici|axisbank|hdfcbank|kotak)\b/iu',
            'url' => '~\b(?:https?\s*:\s*//|www\.)[^\s<>"\']+|(?<![\p{L}\p{N}@._-])(?:[a-z0-9](?:[a-z0-9-]*[a-z0-9])?\.)+(?:com|co|in|org|net|io|me|info|biz|store|shop|online|app|dev|edu|gov|uk|us|au|ae|sg|ca|ly|be)(?:/[^\s<>"\']*)?\b~iu',
            'social_handle' => '/(?<![\p{L}\p{N}._%+\-])@[a-z][a-z0-9_.]{2,29}\b/iu',
        ];

        foreach ($patterns as $kind => $pattern) {
            preg_match_all($pattern, $addresses, $matches);
            foreach ($matches[0] as $match) {
                $findings[$kind.'|'.$match] = ['kind' => $kind, 'match' => $match, 'requires_review' => false];
            }
        }

        preg_match_all('/(?<![\p{L}\p{N}])\+?[\dOoIl][\dOoIl\h().·•-]{7,35}[\dOoIl](?![\p{L}\p{N}])/u', $numbers, $matches);
        foreach ($matches[0] as $match) {
            $originalDigits = (string) preg_replace('/\D/', '', $match);
            $digits = strtr($match, ['O' => '0', 'o' => '0', 'I' => '1', 'l' => '1']);
            $digits = (string) preg_replace('/\D/', '', $digits);
            $length = strlen($digits);

            if (strlen($originalDigits) < 6 || $length < 9 || $length > 17) {
                continue;
            }

            $internationalPrefix = str_starts_with($digits, '00') || str_starts_with($match, '+');
            $findings['phone|'.$digits] = [
                'kind' => 'phone',
                'match' => $match,
                'requires_review' => $length < 10 || ($length > 15 && ! $internationalPrefix),
            ];
        }

        return array_values($findings);
    }

    private function replaceSpokenAddressSeparators(string $value): string
    {
        $value = (string) preg_replace('/(?<=\w)\s*(?:[\[(]\s*at\s*[\])]|\h+at\h+|@)\s*(?=\w)/iu', '@', $value);

        return (string) preg_replace('/(?<=\w)\s*(?:[\[(]\s*dot\s*[\])]|\h+dot\h+|\s+\.\s+)\s*(?=\w)/iu', '.', $value);
    }

    private function normaliseSpokenDigits(string $value): string
    {
        $digits = [
            'zero' => '0', 'oh' => '0', 'one' => '1', 'two' => '2', 'three' => '3', 'four' => '4',
            'five' => '5', 'six' => '6', 'seven' => '7', 'eight' => '8', 'nine' => '9',
        ];

        return (string) preg_replace_callback(
            '/\b(?:'.implode('|', array_keys($digits)).')\b/iu',
            fn (array $match): string => $digits[strtolower($match[0])],
            $value,
        );
    }
}
