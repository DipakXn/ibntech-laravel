---
name: PageViewTracker optimization
overview: Keep PageViewTracker::prepare() request-only (no content DB lookup). In flush(), after the response, resolve content as today, then persist via RecordPageView queued job (insert-only worker) or synchronous record() fallback. Add composite (visited_at, visitor_id) index. Require a running queue worker on staging/production before enabling async tracking; document retries, failed jobs, and backlog checks.
todos:
  - id: flush-resolve-dispatch
    content: "Refactor flush()/record(): resolve content in flush() only; build job payload with resolved content_type/id; sync path unchanged semantics"
    status: completed
  - id: record-page-view-job
    content: "Add RecordPageView ShouldQueue job (insert-only) + analytics config + flush() dispatch with sync fallback"
    status: completed
  - id: composite-index
    content: Additive migration for index (visited_at, visitor_id); update PublicPageViewTrackingTest schema assertion
    status: completed
  - id: tests-env-docs
    content: Queue fake feature test; document ANALYTICS_PAGE_VIEWS_QUEUE / ANALYTICS_QUEUE and worker prerequisite in .env.example
    status: completed
  - id: ops-reliability
    content: "Deploy gate: worker running before ANALYTICS_PAGE_VIEWS_QUEUE=true; retries, failed_jobs, queue:monitor backlog verification"
    status: completed
isProject: false
---

# PageViewTracker performance optimization

## Non-goals (explicit)

Do **not** change:

- Dashboard analytics ([`VisitorAnalyticsService`](app/Services/Analytics/VisitorAnalyticsService.php), Filament widgets/pages)
- Visitor tracking rules ([`PublicPageViewGate`](app/Services/Analytics/PublicPageViewGate.php), excluded IPs, bot/preview gates)
- Cookie consent behavior ([`TrackPublicPageView`](app/Http/Middleware/TrackPublicPageView.php), [`CookieConsentRepository`](app/Services/CookieConsent/CookieConsentRepository.php))
- Any public frontend / theme behavior

---

## Current architecture

```mermaid
sequenceDiagram
    participant Browser
    participant Middleware as TrackPublicPageView
    participant Tracker as PageViewTracker
    participant DB as Database
    participant Queue as QueueWorker

    Browser->>Middleware: GET public HTML page
    Middleware->>Middleware: handle: consent, lightweight prepare, set cookie
    Middleware-->>Browser: 200 HTML response
    Note over Middleware,Tracker: terminate + app terminating
    Middleware->>Tracker: flush()
    Tracker->>DB: SELECT published content id by slug
    alt async enabled and worker available
        Tracker->>DB: INSERT jobs payload
        Queue->>DB: INSERT page_views
    else sync fallback
        Tracker->>DB: INSERT page_views
    end
```

**What is already optimized**

- [`TrackPublicPageView`](app/Http/Middleware/TrackPublicPageView.php) holds a pending view in memory until `terminate()` (and [`AppServiceProvider`](app/Providers/AppServiceProvider.php) registers a second `terminating` `flush()`—harmless because the in-memory queue is cleared on first flush).
- [`PageViewTracker::prepare()`](app/Services/Analytics/PageViewTracker.php) should remain **lightweight**: request-derived fields only (`visitor_id`, `visited_at`, path, route name/parameters, referrer, geo, UA summary). The visitor cookie is set in `handle()` after `prepare()`.

**What still blocks the web worker today (target for change)**

After the response is sent, each tracked page costs **two synchronous DB round-trips** on the **same PHP-FPM worker** in `flush()` / `record()`:

1. [`TrackedContentResolver::resolve()`](app/Services/Analytics/TrackedContentResolver.php) — `SELECT id FROM {model} WHERE slug = ?` (published scope).
2. `PageView::create()` — `INSERT INTO page_views`.

**Optimization scope:** move only step **2** to a queue worker by default on staging/production. Step **1** stays in **`flush()`** (post-response), preserving existing behavior and **avoiding** a content lookup in `prepare()` on the user-facing path.

**Tests encode current behavior**

- [`PublicPageViewTrackingTest`](tests/Feature/PublicPageViewTrackingTest.php) asserts a single `page_views` insert per view and exact index set on the table (no composite index today).
- PHPUnit forces [`QUEUE_CONNECTION=sync`](phpunit.xml), which exercises the **synchronous fallback** path in CI unless tests explicitly assert job dispatch.

---

## Can inserts move to a queue without losing accuracy?

**Yes**, with these constraints (all align with existing product rules):

| Concern | Current behavior | With queued job |
|--------|-------------------|-----------------|
| Visitor identity | UUID in first-party cookie set in middleware `handle()` | **Unchanged** — job does not touch cookies |
| Timestamp | `visited_at = now()` in `prepare()` | **Preserve** — serialize `visited_at` on the job payload; never call `now()` in the worker |
| Request attribution | referrer, country, device, browser, OS in `prepare()` | **Unchanged** — copy into job payload at dispatch time |
| Content type / id | Resolved in `record()` during **`flush()`** via slug lookup | **Unchanged timing** — resolve in **`flush()`** before dispatch; pass resolved `content_type` / `content_id` in payload; **job does not call** `TrackedContentResolver` |
| Dashboard KPIs | Reads `page_views` with date ranges and distinct visitors | **Semantically identical**; counts may lag by worker latency (seconds), not by wrong visitor/time |
| Lead / conversion attribution | [`SubmissionSourceResolver`](app/Services/Analytics/SubmissionSourceResolver.php) — not live joins to `page_views` on submit | **Unaffected** |
| Consent / bots / admin | Gated in `prepare()` | **Unchanged** |

**Acceptable accuracy tradeoffs (document for ops)**

- **Worker outage or sustained `jobs` backlog**: views are delayed; persistent failures after retries are logged to `failed_jobs`—see reliability section below.
- **Admin visitor widgets**: **eventual consistency** when async is enabled (typically sub-minute with a healthy worker).
- **Database queue**: each async view adds one `jobs` insert on the web worker plus one `page_views` insert on the queue worker—net win is **shorter web teardown** and decoupled insert load, not elimination of all writes.

**Not in scope**

- Moving [`TrackedContentResolver::resolve()`](app/Services/Analytics/TrackedContentResolver.php) into `prepare()` — adds a DB query to the path that runs before/at response delivery; **rejected**.
- Resolving content inside the **queue worker** minutes later — differs from today’s flush-time resolution window; **rejected**.

---

## Queue configuration review

| Setting | Current default | Recommendation |
|---------|-----------------|----------------|
| `QUEUE_CONNECTION` | `database` ([`.env.example`](.env.example)) | Keep for deployment parity; **must** run `php artisan queue:work` (or supervisor equivalent) on staging/production when async page views are enabled |
| `DB_QUEUE` | `default` | Optional **`ANALYTICS_QUEUE`** (e.g. `analytics`) for isolation: `queue:work --queue=analytics,default` |
| `after_commit` | `false` | Leave `false` (page views are not tied to request DB transactions) |
| PHPUnit | `sync` | Exercises synchronous fallback; add async dispatch test with `Queue::fake()` |
| Scale-up | Redis in production docs | Same job design if `QUEUE_CONNECTION=redis` |

**Caveat:** Async tracking **must not** be enabled in an environment without a verified running worker (see deploy gate below).

---

## Reliability — retries, failed jobs, backlog

Implement and document together with the job:

| Mechanism | Plan |
|-----------|------|
| **Retries** | [`RecordPageView`](app/Jobs/RecordPageView.php) — `ShouldQueue`, `tries = 3` (align with [`SendLeadSubmissionNotification`](app/Jobs/SendLeadSubmissionNotification.php)), modest `timeout`; standard Laravel backoff between attempts |
| **Failed jobs** | `QUEUE_FAILED_DRIVER=database-uuids` (existing); ops review `failed_jobs` for `RecordPageView` after deploy or alerts |
| **Backlog** | Existing scheduled `queue:monitor` in [`bootstrap/app.php`](bootstrap/app.php) when `QUEUE_CONNECTION=database` (`QUEUE_MONITOR_MAX`, optional `QUEUE_BUSY_ALERT_*` in [`.env.example`](.env.example)) |
| **Deploy verification** | Before/after enabling `ANALYTICS_PAGE_VIEWS_QUEUE=true`: confirm worker process alive; `jobs` table depth not growing unbounded; spot-check new `page_views` rows vs traffic |

---

## Database index: `(visited_at, visitor_id)`

**Today** ([`2026_10_05_000001_create_page_views_table.php`](database/migrations/2026_10_05_000001_create_page_views_table.php)): single-column indexes on `visited_at` and `visitor_id`, plus `path`, `(content_type, content_id)`.

**Query pattern** ([`VisitorAnalyticsService`](app/Services/Analytics/VisitorAnalyticsService.php)): `whereBetween('visited_at', ...)` plus `COUNT(DISTINCT visitor_id)` / `distinct()->count('visitor_id')`.

**Migration (additive)**

- New migration: `$table->index(['visited_at', 'visitor_id']);`
- Update [`test_page_view_schema_is_indexed_and_has_no_ip_or_user_agent_column`](tests/Feature/PublicPageViewTrackingTest.php) to expect the composite index.
- Optional later: drop redundant single `visited_at` index if EXPLAIN confirms left-prefix coverage—not required in first PR.

**Will not fix:** full-table `PageView::query()->count()` for `total_page_views` KPIs.

---

## Recommended implementation

### Phase 1 — `prepare()` stays lightweight; resolve in `flush()` only

1. **No changes** to what `prepare()` captures: request-related data on [`PendingPageView`](app/Services/Analytics/PendingPageView.php) only (no `TrackedContentResolver` in `prepare()`).
2. Refactor persistence entry so **`flush()`** (or a method it calls):
   - Loads the pending view (if any).
   - Calls `TrackedContentResolver::resolve($pending->routeName, $pending->routeParameters)` — **same as today’s `record()`**.
   - Builds a **complete, serializable payload** (pending fields + resolved `content_type` / `content_id`).
3. **Synchronous path** (`record()` or equivalent): insert using that payload — behavior identical to current production.

### Phase 2 — Queued persistence (insert-only job)

1. Add [`app/Jobs/RecordPageView.php`](app/Jobs/RecordPageView.php):
   - Constructor: full snapshot (visitor, `visited_at` as serializable datetime/string, path, content fields, referrer, country, device, browser, OS).
   - `handle()`: **only** `PageView::query()->create([...])` — **no** HTTP, **no** `TrackedContentResolver`.
2. Config in [`config/analytics.php`](config/analytics.php):
   - `'page_views_queue' => env('ANALYTICS_PAGE_VIEWS_QUEUE', false),` — default **false** until ops explicitly enable per environment.
   - `'page_views_queue_name' => env('ANALYTICS_QUEUE', null),`
3. In `flush()`, after content resolution:
   - If `page_views_queue` is **true** **and** `config('queue.default') !== 'sync'`: `RecordPageView::dispatch(...)` (optional `->onQueue(...)`).
   - Else: synchronous insert (local dev, PHPUnit, emergency `ANALYTICS_PAGE_VIEWS_QUEUE=false`).
4. Document in [`.env.example`](.env.example): flags + **prerequisite**: queue worker must be running on staging/production **before** setting `ANALYTICS_PAGE_VIEWS_QUEUE=true`.

### Phase 3 — Composite index migration

1. Additive migration for `(visited_at, visitor_id)`.
2. `php artisan migrate` only (no destructive schema commands).

### Phase 4 — Tests

1. [`PublicPageViewTrackingTest`](tests/Feature/PublicPageViewTrackingTest.php) / [`CookieConsentTest`](tests/Feature/CookieConsentTest.php): pass via sync fallback under PHPUnit `QUEUE_CONNECTION=sync`.
2. New test: with `Queue::fake()` and async config forced on (non-sync connection in test config), assert `RecordPageView` dispatched **once** with payload matching resolved content (same assertions as today’s stored row fields).
3. Optional: dispatch job `handle()` directly and assert row exists.
4. [`VisitorAnalyticsServiceTest`](tests/Feature/VisitorAnalyticsServiceTest.php) and dashboard feature tests — **no service changes expected**.

### Phase 5 — Ops deploy gate (mandatory before async)

**Do not enable `ANALYTICS_PAGE_VIEWS_QUEUE=true` on staging or production until:**

1. Queue worker is installed, supervised, and observed processing jobs (including any existing lead/mail jobs).
2. `queue:monitor` schedule is active (database queue) and backlog stays below `QUEUE_MONITOR_MAX` under normal load.
3. Post-enable smoke test: public page hit → `jobs` consumed → `page_views` row appears with expected `content_type` / `visitor_id`.

**Ongoing:** monitor `failed_jobs` for `RecordPageView`, retry/replay policy documented for ops.

---

## Optional follow-ups (out of scope unless requested)

- Consolidate duplicate `flush()` to middleware **or** `AppServiceProvider::terminating` only.
- Redis queue migration for high traffic.
- Pre-aggregated daily stats for `total_page_views` full count.
- Batching multiple inserts in one job.

---

## Risk summary

- **Low:** Content resolution remains in post-response `flush()`; sync fallback preserves today’s semantics for dev/tests.
- **Medium:** Enabling async without a worker → growing `jobs` backlog and missing `page_views` — mitigated by **default-off flag**, deploy gate, `queue:monitor`, retries, and `failed_jobs`.
- **Low:** Composite index — additive, reversible in migration `down()`.