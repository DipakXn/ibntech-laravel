<?php

namespace App\Services;

use App\Models\Page;
use App\Models\SeoMeta;
use App\Repositories\PageRepository;
use App\Support\ApplicationUrl;
use App\Support\ListingHubs\ListingHub;
use App\Support\Seo\JsonLdScriptEncoder;
use Illuminate\Contracts\Pagination\LengthAwarePaginator;
use Spatie\MediaLibrary\MediaCollections\Models\Media;

class ListingHubSeo
{
    public function __construct(
        protected SeoService $seoService,
        protected PageRepository $pages,
    ) {}

    public function apply(string $slug, int $currentPage = 1, ?LengthAwarePaginator $paginator = null): void
    {
        $fallback = $this->fallbackMeta($slug, $currentPage, $paginator);
        $page = ListingHub::contains($slug)
            ? $this->pages->findPublishedBySlug($slug)
            : null;

        $meta = $page instanceof Page
            ? $this->overlayFilledFields($fallback, $page, $currentPage)
            : $fallback;

        if ($paginator instanceof LengthAwarePaginator) {
            if ($this->filledString($meta['canonical_url'] ?? null) === null || $page === null || $this->filledString($page->seoMeta?->canonical_url) === null) {
                $meta['canonical_url'] = $paginator->url($currentPage);
            }

            $meta['link_prev'] = $paginator->previousPageUrl();
            $meta['link_next'] = $paginator->nextPageUrl();
        }

        $meta = $this->enrichSocialImageMeta($meta, $page);

        $this->seoService->setCurrent($meta);
    }

    /**
     * @return array<string, mixed>
     */
    public function fallbackMeta(string $slug, int $currentPage = 1, ?LengthAwarePaginator $paginator = null): array
    {
        $definition = ListingHub::definition($slug);

        if ($definition === null) {
            throw new \InvalidArgumentException('Unknown listing hub ['.$slug.'].');
        }

        $seo = ListingHub::currentSeo($slug);
        $isPaginated = $currentPage > 1;
        $description = $isPaginated
            ? 'Page '.$currentPage.' of '.lcfirst($seo['meta_description'])
            : $seo['meta_description'];
        $titleBase = $definition['meta_title_base'];
        $ogTitle = $definition['og_title'];

        $canonical = $paginator instanceof LengthAwarePaginator
            ? $paginator->url($currentPage)
            : route($definition['index_route']);

        $meta = [
            'meta_title' => $isPaginated
                ? $titleBase.' - Page '.$currentPage.' | '.config('app.name')
                : $seo['meta_title'],
            'meta_description' => $description,
            'og_title' => $isPaginated ? $ogTitle.' - Page '.$currentPage : $ogTitle,
            'og_description' => $description,
            'twitter_title' => $isPaginated ? $ogTitle.' - Page '.$currentPage : $seo['twitter_title'],
            'twitter_description' => $description,
            'canonical_url' => $canonical,
        ];

        if ($paginator instanceof LengthAwarePaginator) {
            $meta['link_prev'] = $paginator->previousPageUrl();
            $meta['link_next'] = $paginator->nextPageUrl();
        }

        return $meta;
    }

    /**
     * @param  array<string, mixed>  $fallback
     * @return array<string, mixed>
     */
    private function overlayFilledFields(array $fallback, Page $page, int $currentPage): array
    {
        $pageOneFallback = $this->fallbackMeta((string) $page->slug, 1);
        $builtin = ListingHub::currentSeo((string) $page->slug);
        $seoMeta = $page->seoMeta;
        $meta = $pageOneFallback;
        $siteName = (string) config('app.name');

        $metaTitle = $this->filledString($seoMeta?->meta_title);
        $metaDescription = $this->filledString($seoMeta?->meta_description);
        $ogTitle = $this->filledString($seoMeta?->og_title);
        $ogDescription = $this->filledString($seoMeta?->og_description);
        $twitterTitle = $this->filledString($seoMeta?->twitter_title);
        $twitterDescription = $this->filledString($seoMeta?->twitter_description);

        if ($metaTitle !== null) {
            $meta['meta_title'] = $metaTitle;
        }

        if ($metaDescription !== null) {
            $meta['meta_description'] = $metaDescription;
        }

        $ogType = $this->filledString($seoMeta?->og_type);

        // Page SEO forms default og_type to article. Listings have always used website.
        if ($ogType !== null && $ogType !== 'article') {
            $meta['og_type'] = $ogType;
        }

        if ($ogTitle !== null) {
            $meta['og_title'] = $ogTitle;
        } elseif ($metaTitle !== null) {
            $meta['og_title'] = $metaTitle;
        }

        if ($ogDescription !== null) {
            $meta['og_description'] = $ogDescription;
        } elseif ($metaDescription !== null) {
            $meta['og_description'] = $metaDescription;
        }

        if ($twitterTitle !== null && $twitterTitle !== (string) $page->title) {
            $meta['twitter_title'] = $twitterTitle;
        }

        if ($twitterDescription !== null && $twitterDescription !== $builtin['twitter_description']) {
            $meta['twitter_description'] = $twitterDescription;
        }

        foreach ([
            'meta_keywords' => $seoMeta?->meta_keywords,
            'og_site_name' => $seoMeta?->og_site_name,
            'og_locale' => $seoMeta?->og_locale,
            'og_image_alt' => $seoMeta?->og_image_alt,
            'twitter_card_type' => $seoMeta?->twitter_card_type,
            'twitter_creator' => $seoMeta?->twitter_creator,
            'twitter_site' => $seoMeta?->twitter_site,
            'custom_head_code' => $seoMeta?->custom_head_code,
        ] as $key => $value) {
            $filled = $this->filledString($value);

            if ($filled !== null) {
                $meta[$key] = $filled;
            }
        }

        $canonical = $this->filledString($seoMeta?->canonical_url);

        if ($canonical !== null) {
            $meta['canonical_url'] = ApplicationUrl::canonical($canonical);
        } else {
            $meta['canonical_url'] = $fallback['canonical_url'] ?? $pageOneFallback['canonical_url'];
        }

        $robots = $this->robotsFromMeta($seoMeta);

        if ($robots !== null) {
            $meta['robots'] = $robots;
        }

        $ogImage = $this->filledString($seoMeta?->ogImageUrl()) ?: $this->filledString($page->featuredImageUrl());

        if ($ogImage !== null) {
            $meta['og_image'] = $this->environmentAssetUrl($ogImage);
        }

        $twitterImage = $this->filledString($seoMeta?->twitterImageUrl()) ?: $ogImage;

        if ($twitterImage !== null) {
            $meta['twitter_image'] = $this->environmentAssetUrl($twitterImage);
        }

        $jsonLd = $this->filledString($seoMeta?->json_ld);

        if ($jsonLd !== null && JsonLdScriptEncoder::decode($jsonLd) !== null) {
            $meta['json_ld'] = $jsonLd;
        }

        $meta = $this->overlayArticleTiming($meta, $page, $seoMeta);
        $meta = $this->overlayArticleMetadata($meta, $seoMeta);

        if ($currentPage > 1) {
            $meta = $this->paginateMeta($meta, $currentPage, $siteName);
        }

        return $meta;
    }

    /**
     * @param  array<string, mixed>  $meta
     * @return array<string, mixed>
     */
    private function overlayArticleTiming(array $meta, Page $page, ?SeoMeta $seoMeta): array
    {
        $publishedAt = $seoMeta?->published_at ?? $page->publishedAt();
        $modifiedAt = $seoMeta?->modified_at ?? $page->updated_at;

        if ($publishedAt !== null) {
            $meta['published_at'] = $publishedAt->toIso8601String();
        }

        if ($modifiedAt !== null) {
            $modifiedIso = $modifiedAt->toIso8601String();
            $meta['modified_at'] = $modifiedIso;
            $meta['og_updated_time'] = $modifiedIso;
        }

        return $meta;
    }

    /**
     * @param  array<string, mixed>  $meta
     * @return array<string, mixed>
     */
    private function overlayArticleMetadata(array $meta, ?SeoMeta $seoMeta): array
    {
        $author = $this->filledString($seoMeta?->article_author);

        if ($author !== null) {
            $meta['article_author'] = $author;
        }

        $section = $this->filledString($seoMeta?->article_section);

        if ($section !== null) {
            $meta['article_section'] = $section;
        }

        $tags = $this->normalizeArticleTags($seoMeta?->article_tags ?? null);

        if ($tags !== []) {
            $meta['article_tags'] = $tags;
        }

        return $meta;
    }

    /**
     * @param  array<string, mixed>  $meta
     * @return array<string, mixed>
     */
    private function enrichSocialImageMeta(array $meta, ?Page $page): array
    {
        $imageMeta = $meta;

        if ($this->filledString($imageMeta['og_image'] ?? null) === null) {
            try {
                $default = app(WebsiteSettingService::class)->get()->defaultOgImageUrl();
                $default = $this->filledString($default);

                if ($default !== null) {
                    $imageMeta['og_image'] = ApplicationUrl::toApplicationUrl($default);
                }
            } catch (\Throwable) {
            }
        }

        if ($this->filledString($imageMeta['og_image'] ?? null) === null) {
            return $meta;
        }

        $enriched = $this->seoService->enrichImageMetadata($imageMeta, $this->resolveOgImageMedia($page));

        foreach (['og_image_secure_url', 'og_image_width', 'og_image_height', 'og_image_type', 'twitter_image_alt'] as $key) {
            $value = $enriched[$key] ?? null;

            if ($value !== null && $value !== '') {
                $meta[$key] = $value;
            }
        }

        return $meta;
    }

    private function resolveOgImageMedia(?Page $page): ?Media
    {
        $seoMeta = $page?->seoMeta;

        if ($seoMeta instanceof SeoMeta) {
            $media = $seoMeta->getFirstMedia('og_image');

            if ($media instanceof Media) {
                return $media;
            }
        }

        if ($page instanceof Page) {
            $media = $page->getFirstMedia('featured_image');

            if ($media instanceof Media) {
                return $media;
            }
        }

        try {
            $settings = app(WebsiteSettingService::class)->get();
            $media = $settings->getFirstMedia('default_og_image');

            return $media instanceof Media ? $media : null;
        } catch (\Throwable) {
            return null;
        }
    }

    /**
     * @return list<string>
     */
    private function normalizeArticleTags(mixed $tags): array
    {
        if (is_string($tags)) {
            $tags = preg_split('/\s*,\s*/', $tags) ?: [];
        }

        if (! is_array($tags)) {
            return [];
        }

        $normalized = [];

        foreach ($tags as $tag) {
            if (! is_string($tag) && ! is_numeric($tag)) {
                continue;
            }

            $tag = trim((string) $tag);

            if ($tag !== '') {
                $normalized[] = $tag;
            }
        }

        return array_values(array_unique($normalized));
    }

    /**
     * @param  array<string, mixed>  $meta
     * @return array<string, mixed>
     */
    private function paginateMeta(array $meta, int $currentPage, string $siteName): array
    {
        $suffix = ' | '.$siteName;
        $pageLabel = ' - Page '.$currentPage;

        foreach (['meta_title', 'og_title', 'twitter_title'] as $key) {
            if ($key === 'og_title') {
                $value = $this->filledString($meta[$key] ?? null);

                if ($value !== null && ! str_contains($value, $pageLabel)) {
                    $meta[$key] = $value.$pageLabel;
                }

                continue;
            }

            $value = $this->filledString($meta[$key] ?? null);

            if ($value === null) {
                continue;
            }

            if (str_ends_with($value, $suffix)) {
                $meta[$key] = substr($value, 0, -strlen($suffix)).$pageLabel.$suffix;
            } else {
                $meta[$key] = $value.$pageLabel;
            }
        }

        foreach (['meta_description', 'og_description', 'twitter_description'] as $key) {
            $value = $this->filledString($meta[$key] ?? null);

            if ($value !== null) {
                $meta[$key] = 'Page '.$currentPage.' of '.lcfirst($value);
            }
        }

        return $meta;
    }

    private function robotsFromMeta(?SeoMeta $seoMeta): ?string
    {
        if (! $seoMeta instanceof SeoMeta) {
            return null;
        }

        $custom = $this->filledString($seoMeta->custom_meta_robots);

        if ($custom !== null) {
            return $custom;
        }

        $index = $this->filledString($seoMeta->robots_index);
        $follow = $this->filledString($seoMeta->robots_follow);
        $maxSnippet = $seoMeta->robots_max_snippet;
        $maxImagePreview = $this->filledString($seoMeta->robots_max_image_preview);
        $maxSnippetFilled = $this->filledString(is_scalar($maxSnippet) ? (string) $maxSnippet : null);
        $siteDefaults = $this->siteRobotsDefaults();

        if ($index === null && $follow === null && $maxSnippetFilled === null && $maxSnippet !== 0 && $maxSnippet !== '0' && $maxImagePreview === null) {
            return null;
        }

        $parts = [];
        $parts[] = $index ?? ($siteDefaults['robots_index'] ?? 'index');
        $parts[] = $follow ?? ($siteDefaults['robots_follow'] ?? 'follow');

        $resolvedMaxSnippet = $maxSnippet ?? ($siteDefaults['robots_max_snippet'] ?? null);
        $resolvedMaxImagePreview = $maxImagePreview ?? $this->filledString($siteDefaults['robots_max_image_preview'] ?? null);

        if ($this->filledString(is_scalar($resolvedMaxSnippet) ? (string) $resolvedMaxSnippet : null) !== null || $resolvedMaxSnippet === 0 || $resolvedMaxSnippet === '0') {
            $parts[] = 'max-snippet:'.$resolvedMaxSnippet;
        }

        if ($resolvedMaxImagePreview !== null) {
            $parts[] = 'max-image-preview:'.$resolvedMaxImagePreview;
        }

        return implode(', ', $parts);
    }

    /**
     * @return array{robots_index?: string, robots_follow?: string, robots_max_snippet?: mixed, robots_max_image_preview?: mixed}
     */
    private function siteRobotsDefaults(): array
    {
        try {
            $settings = app(WebsiteSettingService::class)->get();

            return [
                'robots_index' => $settings->robots_index ?: 'index',
                'robots_follow' => $settings->robots_follow ?: 'follow',
                'robots_max_snippet' => $settings->robots_max_snippet,
                'robots_max_image_preview' => $settings->robots_max_image_preview,
            ];
        } catch (\Throwable) {
            return [];
        }
    }

    private function environmentAssetUrl(?string $url): ?string
    {
        $url = $this->filledString($url);

        if ($url === null) {
            return null;
        }

        if (str_starts_with($url, '/') || ApplicationUrl::isSameSiteUrl($url)) {
            return ApplicationUrl::toApplicationUrl($url);
        }

        return $url;
    }

    private function filledString(mixed $value): ?string
    {
        if (! is_string($value)) {
            return null;
        }

        $value = trim($value);

        return $value !== '' ? $value : null;
    }
}
