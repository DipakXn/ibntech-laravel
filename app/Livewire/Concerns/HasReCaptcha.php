<?php

namespace App\Livewire\Concerns;

use App\Support\ReCaptcha\ReCaptchaRuleResolver;

trait HasReCaptcha
{
    public ?string $recaptchaToken = null;

    /**
     * Get the validation rules for reCAPTCHA.
     *
     * @return array
     */
    protected function getReCaptchaRules(): array
    {
        if (
            app()->runningUnitTests()
            || app()->environment('testing')
            || defined('PHPUNIT_COMPOSER_INSTALL')
            || defined('PHPUNIT_PARATEST')
        ) {
            return [];
        }

        return app(ReCaptchaRuleResolver::class)->rules();
    }

    /**
     * Dispatch an event to reset the reCAPTCHA widget on the frontend.
     */
    protected function resetReCaptcha(): void
    {
        $this->recaptchaToken = null;
        $this->dispatch('reset-recaptcha');
    }
}
