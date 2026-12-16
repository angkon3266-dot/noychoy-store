<?php

namespace App\Rules;

use Closure;
use Illuminate\Contracts\Validation\ValidationRule;

/**
 * Bangladeshi mobile number: optional +880/880 prefix, then 01[3-9] and eight
 * digits. The single source of truth for the format — controllers should pair
 * it with bd_phone() to canonicalise before storing/matching.
 */
class BdPhone implements ValidationRule
{
    public const PATTERN = '/^(\+?880|0)1[3-9]\d{8}$/';

    public function validate(string $attribute, mixed $value, Closure $fail): void
    {
        // Judged as bd_phone() will store it, so whatever the checkout page
        // accepted the server accepts too. Only spaces and dashes used to be
        // stripped, so a number pasted from contacts or WhatsApp — a no-break
        // space, "(017) 1234-5678", "017.1234.5678", invisible direction marks,
        // or the leading 0 dropped — was refused at Place order while it looked
        // right on screen (16 Dec 2026 review). Letters still fail: a phone
        // field holding words is not a slip of formatting.
        $ok = is_string($value)
            && mb_strlen($value) <= 40
            && ! preg_match('/\p{L}/u', ascii_digits($value))
            && preg_match('/^01[3-9]\d{8}$/', bd_phone($value));

        if (! $ok) {
            $fail('Please enter a valid Bangladeshi mobile number (01XXXXXXXXX).');
        }
    }
}
