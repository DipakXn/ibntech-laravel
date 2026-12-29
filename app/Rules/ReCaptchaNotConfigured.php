<?php

namespace App\Rules;

use Closure;
use Illuminate\Contracts\Validation\ValidationRule;
use Illuminate\Support\Facades\Log;

class ReCaptchaNotConfigured implements ValidationRule
{
    private static bool $logged = false;

    public static function resetLoggedStateForTesting(): void
    {
        self::$logged = false;
    }

    /**
     * @param  \Closure(string): \Illuminate\Translation\PotentiallyTranslatedString  $fail
     */
    public function validate(string $attribute, mixed $value, Closure $fail): void
    {
        if (! self::$logged) {
            self::$logged = true;

            Log::warning('reCAPTCHA is not configured for production form submissions.', [
                'missing_env' => $this->missingEnvVarNames(),
            ]);
        }

        $fail('The reCAPTCHA verification failed. Please try again.');
    }

    /**
     * @return list<string>
     */
    private function missingEnvVarNames(): array
    {
        $missing = [];

        if (! filled(config('services.recaptcha.site_key'))) {
            $missing[] = 'RECAPTCHA_SITE_KEY';
        }

        if (! filled(config('services.recaptcha.secret_key'))) {
            $missing[] = 'RECAPTCHA_SECRET_KEY';
        }

        return $missing;
    }
}