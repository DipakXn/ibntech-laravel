<?php

namespace App\Support\ReCaptcha;

use App\Rules\ReCaptcha;
use App\Rules\ReCaptchaNotConfigured;

class ReCaptchaRuleResolver
{
    public function isConfigured(): bool
    {
        return filled(config('services.recaptcha.site_key'))
            && filled(config('services.recaptcha.secret_key'));
    }

    public function requiresProductionEnforcement(): bool
    {
        return app()->isProduction() && ! $this->isConfigured();
    }

    /**
     * @return array<string, list<mixed>>
     */
    public function rules(): array
    {
        if ($this->isConfigured()) {
            return [
                'recaptchaToken' => ['required', new ReCaptcha()],
            ];
        }

        if (app()->isProduction()) {
            return [
                'recaptchaToken' => ['required', new ReCaptchaNotConfigured()],
            ];
        }

        return [];
    }
}