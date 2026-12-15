---
name: Blog category query optimization
overview: Batch category index aggregates in BlogService, skip the unused search paginator on the default blog index, and add tests—without caching, UI, URL, or slug-order changes.
todos:
  - id: map-and-rollup
    content: Add category_id→root_id map and grouped count rollup in BlogService::parentCategoriesForIndex()
    status: completed
  - id: latest-per-root
    content: Replace per-root limit(1) queries with one ordered published query + first-per-root assignment
    status: completed
  - id: skip-unused-paginate
    content: BlogController::index — call paginatePublished only when search is non-empty; pass empty paginator otherwise
    status: completed
  - id: tests
    content: Add BlogIndexCategoriesTest (behavior, sort, query-count regression including default index)
    status: completed
isProject: false
---

# Optimize BlogService category index queries

## Constraints (non-negotiable)

- **No aggregate caching** in this work—fix query patterns first.
- **No changes** to [`BlogService::INDEX_CATEGORY_SLUGS`](app/Services/BlogService.php), Blade markup ([`resources/views/blog/index.blade.php`](resources/views/blog/index.blade.php) and partials), category URLs, or visible UI behavior.
- **Preserve** category counts, cover (latest) post per root, sort order, search results, and sidebar “Latest Blog Posts” output.
- **Scope:** reduce unnecessary database queries only.

---

## Current behavior

[`BlogController::index`](app/Http/Controllers/BlogController.php) always loads three datasets:

```22:27:app/Http/Controllers/BlogController.php
        $search = trim($request->string('q')->toString());
        $blogs = $this->blogService->paginatePublished(search: $search ?: null);
        $categories = $this->blogService->parentCategoriesForIndex();
        $latestPosts = $this->blogService->latestPublished(6);
```

The view uses them differently:

| Variable | Default `/blog/` (no `q`) | Search `/blog/?q=…` |
|----------|---------------------------|----------------------|
| `$categories` | Category grid (counts + cover) | Not shown |
| `$blogs` | **Not referenced** | Paginated search results |
| `$latestPosts` | Sidebar (6 items) | Sidebar (6 items) |

### Category aggregates (`parentCategoriesForIndex`)

When there is no search query, the main column is driven by `$categories` from [`BlogService::parentCategoriesForIndex()`](app/Services/BlogService.php):

- `$blogCategory->blogs_count` — published posts in root + descendants ([`Category::selfAndDescendantIds()`](app/Models/Category.php))
- `$blogCategory->blogs->first()` — latest post in that subtree (`category`, `media` eager-loaded)
- Sort via `INDEX_CATEGORY_SLUGS`, then `1000 + id` for other roots

**Problem:** Per root, the service runs **two** blog queries (count + `limit(1)`), e.g. ~**10** blog queries for five roots, plus category tree loading.

**Ordering rules:** [`Blog::scopeLatest()`](app/Models/Blog.php) (`COALESCE(published_at, created_at) DESC`) and [`PublishesOnSchedule::scopePublished()`](app/Models/Concerns/PublishesOnSchedule.php).

```mermaid
flowchart TB
  subgraph indexLoad [Blog index DB load today]
    P[paginatePublished always]
    C[parentCategoriesForIndex 2N queries]
    L[latestPublished 6]
  end
  subgraph defaultView [Default index view uses]
    C
    L
  end
  P -.->|unused| defaultView
```

---

## Blog index: `paginatePublished` and `latestPublished(6)` audit

### `latestPublished(6)` — keep as-is (out of scope for code changes)

[`BlogRepository::latestPublished`](app/Repositories/BlogRepository.php):

- One `published()` query with `latest()`, `limit(6)`, `with(['category', 'media'])`.
- Typical SQL shape: 1 select + 2 eager-load queries (categories, media)—**no N+1** when rendering [`blog/partials/sidebar.blade.php`](resources/views/blog/partials/sidebar.blade.php) and [`blog/partials/image.blade.php`](resources/views/blog/partials/image.blade.php) (`category` and `featuredImageUrl` / media are preloaded).

This is appropriate for the sidebar on every index request; **no change planned**.

### `paginatePublished` — one necessary optimization (in scope)

[`BlogRepository::paginatePublished`](app/Repositories/BlogRepository.php) is **efficient when search is active**: single paginated query with `with(['category', 'seoMeta', 'media'])`, no N+1 in [`post-card`](resources/views/blog/partials/post-card.blade.php). Eager-loading `seoMeta` on search results is unused by the card but negligible compared to the pagination itself—**not worth a separate change**.

**Significant issue on the default index:** `paginatePublished` runs on **every** `/blog/` visit even though the view only uses `$blogs` inside `@if($search)`. That adds a **count query + page select** (9 posts) on the hot path that shows category cards—wasted work alongside the 2N category queries.

**Planned fix (controller only, same rendered HTML):**

- When `$search === ''`: do **not** call `paginatePublished`; pass an empty [`LengthAwarePaginator`](https://laravel.com/docs/pagination) (same `$perPage` default as repository: 9) so `compact('blogs', …)` and the `@if($search)` branch behave as today.
- When `$search !== ''`: keep existing `paginatePublished(search: $search)` (and still load `$categories` / `$latestPosts` as now—no UI change).

No view edits required; behavior and output unchanged.

---

## Proposed implementation

### A. Batch category counts and latest cover posts (`BlogService`)

Refactor `parentCategoriesForIndex()` only (optional small [`BlogRepository`](app/Repositories/BlogRepository.php) helpers for grouped count—optional).

1. **Map** — After loading blog roots with `childrenRecursive`, build `category_id → root_id` from each root’s `selfAndDescendantIds()`.
2. **Counts** — One query: `published()`, `whereIn('category_id', …)`, `groupBy('category_id')`, `COUNT(*)`. Roll up in PHP to each root’s `blogs_count`.
3. **Latest per root** — One `published()`, `whereIn`, `latest()`, `with(['category', 'media'])` query; iterate in order; assign first blog per root; optional early exit when all roots with posts are satisfied. Set `blogs` relation to a 0-or-1-item collection (same shape as today’s `limit(1)->get()`).
4. **Sort** — Unchanged `sortBy` / `values()` on `INDEX_CATEGORY_SLUGS`.

**Target blog-query budget for category block:** category tree + **2** blog queries (count group + latest scan) + eager loads—not **2 × roots**.

Private helpers on `BlogService` (e.g. `blogCategoryIdToRootIdMap`, rollup, latest-by-root) are encouraged for clarity and unit testing.

### B. Skip unused pagination on default index (`BlogController`)

Conditional `paginatePublished` as described in the audit above.

---

## Tests

Add [`tests/Feature/BlogIndexCategoriesTest.php`](tests/Feature/BlogIndexCategoriesTest.php) following [`BlogCategoryPaginationTest`](tests/Feature/BlogCategoryPaginationTest.php) (`RefreshDatabase`, `withoutVite()`).

| Test | Asserts |
|------|---------|
| **Counts include descendants** | Posts on child category only → root card shows correct count text on `/blog/`. |
| **Latest cover post** | Two posts in same tree → cover reflects newer per `COALESCE(published_at, created_at)`. |
| **Excludes unpublished / scheduled** | Draft / future `published_at` excluded from count and cover. |
| **Sort order** | Category `<h2>` order matches `INDEX_CATEGORY_SLUGS` then id for extras. |
| **Search unchanged** | `GET /blog/?q=term` still returns matching posts and pagination. |
| **Query regression — categories** | Query log around `parentCategoriesForIndex()` with 3+ roots: `blogs` SQL count ≤ tight bound (e.g. 3), not `2 × roots + 1`. |
| **Query regression — default index** | `GET /blog/` without `q`: no paginator count/select pattern (e.g. no `limit 9` / total count for main listing) while sidebar + categories still render. |

Run: `php artisan test --filter=BlogIndexCategories` plus smoke on `BlogCategoryPaginationTest`.

---

## Verification checklist (manual)

- `/blog/` — category grid, counts, covers, sidebar latest posts unchanged.
- `/blog/?q=…` — search results and pagination unchanged.
- Category URLs and card links unchanged.

---

## Out of scope

- **Caching** category or index aggregates (Redis, TTL, etc.).
- **`INDEX_CATEGORY_SLUGS`**, Blade/views, category routes/URLs, or any UI copy/layout change.
- **Changing `latestPublished(6)`** implementation (already a single bounded query with eager loads).
- **Trimming `seoMeta`** from search pagination eager loads (minor; search path only).
- **Search-mode optimization** of loading `parentCategoriesForIndex()` when the main column does not show categories (would save queries but is not required for the stated category-batch goal; can be a follow-up if desired).