<?php

namespace App\Rules;

use App\Support\Seo\JsonLdScriptEncoder;
use Closure;
use Illuminate\Contracts\Validation\ValidationRule;

class ValidJsonLd implements ValidationRule
{
    public function validate(string $attribute, mixed $value, Closure $fail): void
    {
        if (! is_string($value) || trim($value) === '') {
            return;
        }

        if (! JsonLdScriptEncoder::isValidJsonLd($value)) {
            $fail('JSON-LD must be valid JSON (object or array).');
        }
    }
}