<?php

namespace App\Rules;

use App\Support\ReCaptcha\ReCaptchaSiteVerify;
use Closure;
use Illuminate\Contracts\Validation\ValidationRule;

class ReCaptcha implements ValidationRule
{
    /**
     * Run the validation rule.
     *
     * @param  \Closure(string): \Illuminate\Translation\PotentiallyTranslatedString  $fail
     */
    public function validate(string $attribute, mixed $value, Closure $fail): void
    {
        if (empty($value)) {
            $fail('The reCAPTCHA verification is required.');

            return;
        }

        $result = app(ReCaptchaSiteVerify::class)->verify(is_string($value) ? $value : (string) $value);

        if (! $result->passed) {
            $fail('The reCAPTCHA verification failed. Please try again.');
        }
    }
}