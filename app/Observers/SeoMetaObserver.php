<?php

namespace App\Observers;

use App\Models\SeoMeta;
use App\Models\User;
use App\Support\MediaLibrary\MediaLibraryReferenceSync;
use App\Support\Seo\JsonLdScriptEncoder;
use Illuminate\Validation\ValidationException;

class SeoMetaObserver
{
    public function saved(SeoMeta $seoMeta): void
    {
        app(MediaLibraryReferenceSync::class)->syncReferencedIn($seoMeta);
    }

    public function saving(SeoMeta $seoMeta): void
    {
        $actor = auth()->user();

        if ($actor instanceof User && ! $actor->isAdministrator()) {
            if ($seoMeta->isDirty('custom_head_code')) {
                $seoMeta->custom_head_code = $seoMeta->getOriginal('custom_head_code');
            }

            if ($seoMeta->isDirty('json_ld')) {
                $seoMeta->json_ld = $seoMeta->getOriginal('json_ld');
            }

            return;
        }

        if ($seoMeta->isDirty('json_ld') && $this->nonEmpty($seoMeta->json_ld)) {
            if (! JsonLdScriptEncoder::isValidJsonLd($seoMeta->json_ld)) {
                throw ValidationException::withMessages([
                    'json_ld' => 'JSON-LD must be valid JSON (object or array).',
                ]);
            }
        }
    }

    private function nonEmpty(mixed $value): bool
    {
        return is_string($value) && trim($value) !== '';
    }
}