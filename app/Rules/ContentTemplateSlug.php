<?php

namespace App\Rules;

use App\Services\ContentTemplateScaffold;
use App\Support\ContentTemplates\ContentTemplateKind;
use App\Support\ListingHubs\ListingHub;
use Closure;
use Illuminate\Contracts\Validation\ValidationRule;
use Illuminate\Validation\ValidationException;

class ContentTemplateSlug implements ValidationRule
{
    public function __construct(
        private readonly ContentTemplateKind $kind,
        private readonly ?string $currentSlug = null,
    ) {}

    public function validate(string $attribute, mixed $value, Closure $fail): void
    {
        $slug = (string) $value;
        $allowReserved = $this->kind === ContentTemplateKind::Page
            && $this->currentSlug !== null
            && $this->currentSlug === $slug
            && ListingHub::contains($slug);

        try {
            app(ContentTemplateScaffold::class)->assertSlug($this->kind, $slug, $allowReserved);
        } catch (ValidationException $exception) {
            $fail((string) collect($exception->errors())->flatten()->first());
        }
    }
}
