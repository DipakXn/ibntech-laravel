<?php

namespace App\Livewire\Concerns;

use Illuminate\Support\Facades\RateLimiter;
use Livewire\Attributes\Locked;

trait ProtectsFormSubmissions
{
    use SanitizesPublicFormInput;

    public string $website = '';

    #[Locked]
    public int $formLoadedAt = 0;

    public function bootProtectsFormSubmissions(): void
    {
        if ($this->formLoadedAt === 0) {
            $this->formLoadedAt = time();
        }
    }

    protected function sanitizeSpamProtectionFields(): void
    {
        $this->website = $this->sanitizePublicFormString($this->website);
    }

    protected function isAutomatedSpamSubmission(): bool
    {
        if ($this->website !== '') {
            return true;
        }

        if (app()->runningUnitTests()) {
            return false;
        }

        return (time() - $this->formLoadedAt) < 2;
    }

    protected function isSubmissionRateLimited(): bool
    {
        return RateLimiter::tooManyAttempts($this->submissionRateLimitKey(), 5);
    }

    protected function recordSubmissionRateLimitHit(): void
    {
        RateLimiter::hit($this->submissionRateLimitKey(), 60);
    }

    protected function rejectSubmissionRateLimit(string $errorField = 'email'): bool
    {
        if (! $this->isSubmissionRateLimited()) {
            return false;
        }

        $this->addError($errorField, 'Too many submissions. Please try again shortly.');

        return true;
    }

    protected function submissionRateLimitKey(): string
    {
        $formKey = property_exists($this, 'formName') && is_string($this->formName) && $this->formName !== ''
            ? $this->formName
            : class_basename(static::class);

        return 'form-submission:'.$formKey.':'.(request()->ip() ?? 'unknown');
    }

    protected function respondToAutomatedSpamSubmission(): void
    {
        $this->website = '';

        if (method_exists($this, 'publishedThankYouUrl')) {
            $thankYouUrl = $this->publishedThankYouUrl();

            if (is_string($thankYouUrl) && $thankYouUrl !== '') {
                $this->redirect($thankYouUrl);

                return;
            }
        }

        $this->submitted = true;
        $this->dispatch('form-success-revealed');

        if (method_exists($this, 'resetReCaptcha')) {
            $this->resetReCaptcha();
        }
    }
}