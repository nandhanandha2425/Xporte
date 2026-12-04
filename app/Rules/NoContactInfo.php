<?php

namespace App\Rules;

use App\Domain\Moderation\ContactInfoDetector;
use Closure;
use Illuminate\Contracts\Validation\ValidationRule;

final class NoContactInfo implements ValidationRule
{
    public function __construct(private readonly ContactInfoDetector $detector = new ContactInfoDetector) {}

    public function validate(string $attribute, mixed $value, Closure $fail): void
    {
        if (! is_string($value)) {
            return;
        }

        foreach ($this->detector->detect($value) as $finding) {
            if (! $finding['requires_review']) {
                $fail('Remove contact details, payment handles and external links from this field.');

                return;
            }
        }
    }
}
