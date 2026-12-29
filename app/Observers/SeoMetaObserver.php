<?php

namespace App\Observers;

use App\Models\Page;
use App\Models\SeoMeta;
use App\Models\User;
use App\Services\PublicContent\PublicContentCacheService;
use App\Support\MediaLibrary\MediaLibraryReferenceSync;
use App\Support\Seo\JsonLdScriptEncoder;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Validation\ValidationException;

class SeoMetaObserver
{
    public function saved(SeoMeta $seoMeta): void
    {
        app(MediaLibraryReferenceSync::class)->syncReferencedIn($seoMeta);
        $this->forgetParentContentCache($seoMeta);
    }

    public function deleted(SeoMeta $seoMeta): void
    {
        $this->forgetParentContentCache($seoMeta);
    }

    private function forgetParentContentCache(SeoMeta $seoMeta): void
    {
        $parent = $seoMeta->metable;

        if (! $parent instanceof Model) {
            return;
        }

        app(PublicContentCacheService::class)->forgetFor($parent);

        if ($parent instanceof Page && $parent->slug === PublicContentCacheService::PAGE_HOME_SLUG) {
            app(PublicContentCacheService::class)->forgetSlug(Page::class, PublicContentCacheService::PAGE_HOME_SLUG);
        }
    }

    public function saving(SeoMeta $seoMeta): void
    {
        $actor = auth()->user();

        if ($seoMeta->isDirty('json_ld') && $this->nonEmpty($seoMeta->json_ld)) {
            if (! JsonLdScriptEncoder::isValidJsonLd($seoMeta->json_ld)) {
                throw ValidationException::withMessages([
                    'json_ld' => 'JSON-LD must be valid JSON (object or array).',
                ]);
            }
        }

        if ($actor instanceof User && ! $actor->isAdministrator()) {
            if ($seoMeta->isDirty('custom_head_code')) {
                $seoMeta->custom_head_code = $seoMeta->getOriginal('custom_head_code');
            }

            if ($seoMeta->isDirty('json_ld')) {
                $seoMeta->json_ld = $seoMeta->getOriginal('json_ld');
            }
        }
    }

    private function nonEmpty(mixed $value): bool
    {
        return is_string($value) && trim($value) !== '';
    }
}