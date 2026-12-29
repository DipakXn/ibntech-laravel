<?php

namespace App\Services;

use App\Models\Blog;
use App\Models\Category;
use App\Repositories\BlogRepository;
use Illuminate\Contracts\Pagination\LengthAwarePaginator;
use Illuminate\Database\Eloquent\Collection;

class BlogService
{
    /**
     * Display order for /blog parent category cards.
     *
     * @var list<string>
     */
    public const INDEX_CATEGORY_SLUGS = [
        'cybersecurity',
        'cloud',
        'finance-and-accounting',
        'civil-engineering',
        'back-office-services',
    ];

    public function __construct(
        protected BlogRepository $blogs,
        protected SeoService $seoService
    ) {}

    public function paginatePublished(?string $categorySlug = null, ?string $search = null): LengthAwarePaginator
    {
        return $this->blogs->paginatePublished($categorySlug, $search);
    }

    public function paginatePublishedForCategoryIds(
        array $categoryIds,
        int $perPage = 15,
        int $page = 1,
        ?string $path = null
    ): LengthAwarePaginator {
        return $this->blogs->paginatePublishedForCategoryIds($categoryIds, $perPage, $page, $path);
    }

    public function parentCategoriesForIndex(): Collection
    {
        $categories = Category::query()
            ->forModule(Category::MODULE_BLOG)
            ->roots()
            ->with('childrenRecursive')
            ->get();

        $categoryIdToRootId = $this->blogCategoryIdToRootIdMap($categories);
        $countsByRootId = $this->publishedCountsByRootId($categoryIdToRootId);
        $latestByRootId = $this->latestPublishedBlogsByRootId($categoryIdToRootId, $countsByRootId);

        foreach ($categories as $category) {
            $category->setAttribute('blogs_count', $countsByRootId[$category->id] ?? 0);
            $latest = $latestByRootId[$category->id] ?? null;
            $category->setRelation(
                'blogs',
                $latest instanceof Blog ? new Collection([$latest]) : new Collection()
            );
        }

        return $categories
            ->sortBy(function (Category $category): int {
                $index = array_search($category->slug, self::INDEX_CATEGORY_SLUGS, true);

                return $index === false ? 1000 + (int) $category->id : $index;
            })
            ->values();
    }

    /**
     * @param  Collection<int, Category>  $roots
     * @return array<int, int>
     */
    private function blogCategoryIdToRootIdMap(Collection $roots): array
    {
        $map = [];

        foreach ($roots as $root) {
            foreach ($root->selfAndDescendantIds() as $categoryId) {
                $map[$categoryId] = $root->id;
            }
        }

        return $map;
    }

    /**
     * @param  array<int, int>  $categoryIdToRootId
     * @return array<int, int>
     */
    private function publishedCountsByRootId(array $categoryIdToRootId): array
    {
        $categoryIds = array_keys($categoryIdToRootId);

        if ($categoryIds === []) {
            return [];
        }

        $countsByCategoryId = Blog::query()
            ->published()
            ->whereIn('category_id', $categoryIds)
            ->groupBy('category_id')
            ->selectRaw('category_id, COUNT(*) as aggregate')
            ->pluck('aggregate', 'category_id');

        $countsByRootId = [];

        foreach ($countsByCategoryId as $categoryId => $count) {
            $rootId = $categoryIdToRootId[(int) $categoryId] ?? null;

            if ($rootId === null) {
                continue;
            }

            $countsByRootId[$rootId] = ($countsByRootId[$rootId] ?? 0) + (int) $count;
        }

        return $countsByRootId;
    }

    /**
     * @param  array<int, int>  $categoryIdToRootId
     * @param  array<int, int>  $countsByRootId
     * @return array<int, Blog>
     */
    private function latestPublishedBlogsByRootId(array $categoryIdToRootId, array $countsByRootId): array
    {
        $categoryIds = array_keys($categoryIdToRootId);

        if ($categoryIds === []) {
            return [];
        }

        $rootsWithPosts = array_keys(array_filter($countsByRootId, fn (int $count): bool => $count > 0));

        if ($rootsWithPosts === []) {
            return [];
        }

        $latestByRootId = [];
        $blogs = Blog::query()
            ->published()
            ->whereIn('category_id', $categoryIds)
            ->latest()
            ->with(['category', 'media'])
            ->get();

        foreach ($blogs as $blog) {
            $rootId = $categoryIdToRootId[$blog->category_id] ?? null;

            if ($rootId === null || isset($latestByRootId[$rootId])) {
                continue;
            }

            $latestByRootId[$rootId] = $blog;

            if (count($latestByRootId) === count($rootsWithPosts)) {
                break;
            }
        }

        return $latestByRootId;
    }

    public function getPublishedBySlug(string $slug): ?Blog
    {
        $blog = $this->blogs->findPublishedBySlug($slug);

        if ($blog) {
            $this->seoService->setCurrentForModel($blog);
        }

        return $blog;
    }

    public function latestPublished(int $limit = 3): Collection
    {
        return $this->blogs->latestPublished($limit);
    }
}