<?php

namespace App\Support\ListingHubs;

use App\Filament\Resources\Pages\PageResource;
use App\Models\Page;
use App\Support\PathPageUrl;

final class ListingHub
{
    /**
     * @return list<string>
     */
    public static function slugs(): array
    {
        return array_keys(self::definitions());
    }

    public static function contains(?string $slug): bool
    {
        return is_string($slug) && $slug !== '' && array_key_exists($slug, self::definitions());
    }

    public static function isHubPage(?Page $page): bool
    {
        return $page instanceof Page && self::contains((string) $page->slug);
    }

    /**
     * @return array{
     *     slug: string,
     *     title: string,
     *     public_path: string,
     *     index_route: string,
     *     page_route: ?string,
     *     paginated: bool,
     *     meta_title_base: string,
     *     meta_description: string,
     *     og_title: string
     * }|null
     */
    public static function definition(string $slug): ?array
    {
        return self::definitions()[$slug] ?? null;
    }

    public static function publicUrl(string $slug): ?string
    {
        $definition = self::definition($slug);

        if ($definition === null) {
            return null;
        }

        return PathPageUrl::withTrailingSlash(url($definition['public_path']));
    }

    public static function pageEditUrl(string $slug): ?string
    {
        $page = Page::query()->where('slug', $slug)->first();

        if (! $page instanceof Page) {
            return null;
        }

        return PageResource::getUrl('edit', ['record' => $page]);
    }

    /**
     * Current public listing SEO, matching the hardcoded controller values.
     *
     * @return array{
     *     meta_title: string,
     *     meta_description: string,
     *     og_title: string,
     *     og_description: string,
     *     twitter_title: string,
     *     twitter_description: string
     * }
     */
    public static function currentSeo(string $slug): array
    {
        $definition = self::definition($slug);

        if ($definition === null) {
            throw new \InvalidArgumentException('Unknown listing hub ['.$slug.'].');
        }

        $siteName = (string) config('app.name');
        $description = $definition['meta_description'];
        $ogTitle = $definition['og_title'];

        return [
            'meta_title' => $definition['meta_title_base'].' | '.$siteName,
            'meta_description' => $description,
            'og_title' => $ogTitle,
            'og_description' => $description,
            'twitter_title' => $ogTitle,
            'twitter_description' => $description,
        ];
    }

    /**
     * @return array<string, array{
     *     slug: string,
     *     title: string,
     *     public_path: string,
     *     index_route: string,
     *     page_route: ?string,
     *     paginated: bool,
     *     meta_title_base: string,
     *     meta_description: string,
     *     og_title: string
     * }>
     */
    public static function definitions(): array
    {
        return [
            'blog' => [
                'slug' => 'blog',
                'title' => 'Blog',
                'public_path' => '/blog',
                'index_route' => 'blog.index',
                'page_route' => null,
                'paginated' => false,
                'meta_title_base' => 'Blog',
                'meta_description' => 'Explore expert insights, tips, and updates on accounting, finance, automation, and outsourcing from IBN Tech Blog.',
                'og_title' => 'Blog',
            ],
            'article' => [
                'slug' => 'article',
                'title' => 'Article',
                'public_path' => '/article',
                'index_route' => 'articles.index',
                'page_route' => 'articles.page',
                'paginated' => true,
                'meta_title_base' => 'Articles',
                'meta_description' => 'Explore insights on bookkeeping, payroll, tax, and automation from IBN Technologies. Stay informed with expert articles on finance outsourcing.',
                'og_title' => 'Articles',
            ],
            'case-study' => [
                'slug' => 'case-study',
                'title' => 'Case Studies',
                'public_path' => '/case-study',
                'index_route' => 'case-studies.index',
                'page_route' => 'case-studies.page',
                'paginated' => true,
                'meta_title_base' => 'Case Studies',
                'meta_description' => 'Explore IBN case studies to see how our tailored finance and accounting solutions helped businesses boost efficiency, accuracy, and sustainable growth.',
                'og_title' => 'Case Studies',
            ],
            'ebook' => [
                'slug' => 'ebook',
                'title' => 'Ebooks',
                'public_path' => '/ebook',
                'index_route' => 'ebooks.index',
                'page_route' => 'ebooks.page',
                'paginated' => true,
                'meta_title_base' => 'eBooks',
                'meta_description' => 'Explore free finance and accounting eBooks from IBN Tech—insights, expert tips & practical guides to sharpen your skills and boost business success.',
                'og_title' => 'eBooks',
            ],
            'whitepapers' => [
                'slug' => 'whitepapers',
                'title' => 'White Papers',
                'public_path' => '/whitepapers',
                'index_route' => 'white-papers.index',
                'page_route' => 'white-papers.page',
                'paginated' => true,
                'meta_title_base' => 'White Papers',
                'meta_description' => 'Read articles on Assistance to CFO, How Profit Cents Adds Value to CFOs, How IBN Helping CFO’s by Combining Efforts with Profit Cents and many more',
                'og_title' => 'White Papers',
            ],
            'pressrelease' => [
                'slug' => 'pressrelease',
                'title' => 'Press release',
                'public_path' => '/pressrelease',
                'index_route' => 'pressrelease.index',
                'page_route' => 'pressrelease.page',
                'paginated' => true,
                'meta_title_base' => 'Press & Media',
                'meta_description' => 'Check out IBN Technologies top news and press releases to remain up to date with the operations of the leading outsourcing firm.',
                'og_title' => 'Press & Media',
            ],
        ];
    }

    /**
     * @return array<string, string>
     */
    public static function slugForIndexRoute(string $routeName): ?string
    {
        foreach (self::definitions() as $slug => $definition) {
            if ($definition['index_route'] === $routeName || $definition['page_route'] === $routeName) {
                return $slug;
            }
        }

        return null;
    }
}
