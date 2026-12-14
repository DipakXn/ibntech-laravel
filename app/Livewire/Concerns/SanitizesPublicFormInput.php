<?php

namespace App\Livewire\Concerns;

trait SanitizesPublicFormInput
{
    protected function sanitizePublicFormString(?string $value): string
    {
        return trim(strip_tags((string) $value));
    }
}