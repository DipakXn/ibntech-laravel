<?php

namespace App\Services\PublicContent;

use App\Models\Article;
use App\Models\CaseStudy;
use App\Models\Ebook;
use App\Models\Industry;
use App\Models\LandingPage;
use App\Models\Newsletter;
use App\Models\Page;
use App\Models\PressRelease;
use App\Models\WhitePaper;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Support\Facades\Cache;

class PublicContentCacheService
{
    public const PAGE_HOME_SLUG = 'home';

    /**
     * @var array<class-string<Model>, string>
     */
    private const PREFIX_BY_MODEL = [
        Page::class => 'page',
        Industry::class => 'industry',
        Article::class => 'article',
        CaseStudy::class => 'case-study',
        Ebook::class => 'ebook',
        WhitePaper::class => 'white-paper',
        PressRelease::class => 'press-release',
        LandingPage::class => 'landing-page',
        Newsletter::class => 'newsletter',
    ];

    /**
     * @return list<class-string<Model>>
     */
    public static function cachedModels(): array
    {
        return array_keys(self::PREFIX_BY_MODEL);
    }

    /**
     * @param  class-string<Model>|Model  $model
     */
    public function keyFor(Model|string $model, string $slug): ?string
    {
        $prefix = $this->prefixFor($model);

        if ($prefix === null || $slug === '') {
            return null;
        }

        return "{$prefix}:{$slug}";
    }

    public function pageHomeKey(): string
    {
        return (string) $this->keyFor(Page::class, self::PAGE_HOME_SLUG);
    }

    /**
     * @param  class-string<Model>|Model  $model
     */
    public function forgetSlug(Model|string $model, string $slug): void
    {
        $key = $this->keyFor($model, $slug);

        if ($key !== null) {
            Cache::forget($key);
        }
    }

    public function forgetFor(Model $model): void
    {
        $slug = $model->getAttribute('slug');

        if (is_string($slug) && $slug !== '') {
            $this->forgetSlug($model, $slug);
        }

        if ($model->wasChanged('slug') || $model->isDirty('slug')) {
            $original = $model->getOriginal('slug');

            if (is_string($original) && $original !== '') {
                $this->forgetSlug($model, $original);
            }
        }

        if ($model instanceof Page) {
            $this->forgetPageHomeIfApplicable($model);
        }
    }

    public function forgetOnDelete(Model $model): void
    {
        $slug = $model->getAttribute('slug');

        if (is_string($slug) && $slug !== '') {
            $this->forgetSlug($model, $slug);
        }

        if ($model instanceof Page && $slug === self::PAGE_HOME_SLUG) {
            Cache::forget($this->pageHomeKey());
        }
    }

    /**
     * @param  class-string<Model>|Model  $model
     */
    private function prefixFor(Model|string $model): ?string
    {
        $class = is_string($model) ? $model : $model::class;

        return self::PREFIX_BY_MODEL[$class] ?? null;
    }

    private function forgetPageHomeIfApplicable(Page $page): void
    {
        $slug = $page->getAttribute('slug');
        $slugChanged = $page->wasChanged('slug') || $page->isDirty('slug');
        $originalSlug = $slugChanged ? $page->getOriginal('slug') : null;

        $touchesHome = $slug === self::PAGE_HOME_SLUG
            || (is_string($originalSlug) && $originalSlug === self::PAGE_HOME_SLUG);

        if ($touchesHome) {
            Cache::forget($this->pageHomeKey());
        }
    }
}
