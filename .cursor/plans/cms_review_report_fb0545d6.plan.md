---
name: CMS review report
overview: "Read-only review of the IBN Technologies Laravel 12 CMS: editorial data models, lead and SEO systems, Filament admin, and public site. No critical remote-compromise bugs were found. The highest-value work is locking down maintenance and public forms, stopping stale page caches, and tightening the duplicated content models."
todos:
  - id: fix-maintenance-livewire
    content: Stop trusting Referer for Livewire access during maintenance; update MaintenanceModeTest
    status: pending
  - id: form-abuse-and-recaptcha
    content: Share landing-form rate limit, honeypot, and timing checks; fail closed on reCAPTCHA in production
    status: pending
  - id: bust-content-cache
    content: Forget page and editorial repository cache keys on save, delete, and slug change
    status: pending
  - id: lock-raw-seo
    content: JSON-encode json_ld and restrict custom_head_code to administrators
    status: pending
  - id: data-integrity
    content: Remove Lead status from fillable; unique seo_meta morph; composite status/published_at indexes; align scopePublished
    status: pending
isProject: false
---

# IBN Technologies CMS — Project Review

This is a company marketing site and CMS (Laravel 12, Filament v5, Livewire forms, Spatie Media Library). Public pages are Blade templates; content, leads, SEO, redirects, analytics, cookies, health, and queues are managed in the admin panel. There is no public API. Findings below are from the current code, not a generic checklist.

**What is already strong:** explicit `$fillable` (no `$guarded = []`), signed preview and PDF download URLs, redirect validation, log-path hardening, deploy excludes for `.env` and uploads, lead creation that does not accept `status` from public forms, and scheduled publishing on editorial types via [`PublishesOnSchedule`](app/Models/Concerns/PublishesOnSchedule.php).

---

## 1. Model improvements

### 1.1 Six near-duplicate editorial models

[`Article`](app/Models/Article.php), [`Blog`](app/Models/Blog.php), [`CaseStudy`](app/Models/CaseStudy.php), [`Ebook`](app/Models/Ebook.php), [`PressRelease`](app/Models/PressRelease.php), and [`WhitePaper`](app/Models/WhitePaper.php) repeat fillable fields, `category()`, `seoMeta()`, casts, media collections, and `featuredImageUrl()`.

**Why:** a media-URL or publication bug has to be fixed six times. Blog already drifted: it reimplements `publishedAt()` and `scopeLatest` instead of using [`HasPublishedAt`](app/Models/Concerns/HasPublishedAt.php).

**Change:** add a shared `HasEditorialContent` (or abstract base) for the common shape, and a single featured-image helper. Keep type-specific bits on the subclass (Blog conversions, Case Study / eBook `download_pdf`, Article TOC). Add `HasPublishedAt` to `Blog` and delete the duplicate scope.

### 1.2 Publication rules differ by content type

Editorial models hide future `published_at` in `scopePublished`. [`Page`](app/Models/Page.php) (lines 39–42), and the same pattern on `LandingPage`, `Industry`, and `Newsletter`, only check `status = published`. Filament still shows `published_at` on those forms, and sitemap eligibility only applies the schedule check to editorial models.

**Why:** a page set to published with a future date is live immediately. Editors will treat `published_at` as a schedule.

**Change:** use the same `published_at <= now()` (or null) clause on Page, Landing Page, Industry, and Newsletter, or label the field “display date” in the form and stop treating it as a gate.

### 1.3 `Category` only knows about blogs

[`Category`](app/Models/Category.php) defines `blogs()` and a `module` constant, but not `articles()`, `caseStudies()`, `ebooks()`, `pressReleases()`, or `whitePapers()`. The foreign key is `category_id` with no check that the category’s module matches the content type. Filament filters the dropdown; imports and tinker do not.

**Change:** add the missing `hasMany` relations. On save, reject a category whose `module` does not match the model. A database check is optional and engine-dependent.

### 1.4 `SeoMeta` is not a real one-to-one

Models use `morphOne`, but the `seo_meta` migration only indexes `metable_type` + `metable_id`. [`SeoMeta`](app/Models/SeoMeta.php) also lists `metable_id` and `metable_type` in `$fillable`. `json_ld` is a long text column with no cast. `article_author_id` has no `belongsTo(User::class)`.

**Change:** unique index on `(metable_type, metable_id)`. Remove the morph keys from `$fillable` and create rows only through the relation. Cast or validate `json_ld` as JSON. Add `author()`.

### 1.5 `Lead` workflow is only new vs spam

[`Lead`](app/Models/Lead.php) (`form_submissions`) stores contact fields plus an unschema’d `payload`. `status` is fillable even though [`LeadService`](app/Services/LeadService.php) does not set it from the public form. There is no owner, stage, or notes.

**Change:** drop `status` from `$fillable` and set it in Filament with `forceFill` or a dedicated method. If sales workflow is added later, use an enum (`new`, `contacted`, `qualified`, `spam`) instead of a free string.

### 1.6 Status, role, and module are strings

Editorial `status`, `Lead.status`, `User.role`, and `Category.module` are string constants. [`EditorialPublicationObserver`](app/Observers/EditorialPublicationObserver.php) already normalizes status.

**Change:** backed enums with Eloquent casts so invalid values fail in PHP rather than only in the observer.

### 1.7 Singleton and counter races

- [`MediaLibrary::singleton()`](app/Models/MediaLibrary.php) can insert two rows on a cold start.
- [`CookieConsentMetric::record()`](app/Models/CookieConsentMetric.php) can double-create the counter row.
- [`WebsiteSettingService::current()`](app/Services/WebsiteSettingService.php) does `first()` then `create()` with no unique row constraint, then caches forever.

**Change:** `firstOrCreate` inside a transaction, plus a single-row guarantee (fixed id or unique sentinel). Increment metrics with a locked `UPDATE`.

### 1.8 Indexes and factories

Editorial tables are queried by `status` and `published_at` (listings and [`PublishScheduledContent`](app/Console/Commands/PublishScheduledContent.php)) but migrations index `published_at`, not `status`. Blog search uses `LIKE` on block JSON in [`BlogRepository`](app/Repositories/BlogRepository.php).

Only four factories exist (`User`, `EmailLog`, `SmtpSetting`, `FormNotificationSetting`).

**Change:** composite index `(status, published_at)` on editorial tables. Add factories for `Page`, `Blog`, `Lead`, `Category`, and `SeoMeta`. For blog search, store a plain-text column (or Scout) instead of scanning JSON.

### 1.9 Dead model

[`App\Models\Media`](app/Models/Media.php) is unused. Spatie uses its own `Media` model. Remove it after confirming nothing reads a legacy `media` table through this class, or mark it deprecated in a comment until that check is done.

### 1.10 `HasBlockContent` runs on every save

[`HasBlockContent`](app/Models/Concerns/HasBlockContent.php) loads all `content_blocks` media and deletes orphans on every `saved` event. That is correct for the editor and expensive for WordPress imports.

**Change:** a flag or queued prune so importers can skip the scan.

---

## 2. New features and modules

These are gaps in the current product, not items that already exist (redirects, testimonials, media library, spam/CSV, visitor analytics, health, and queues are already built).

- **Managed navigation.** Header and footer links are hardcoded in Blade (for example [`resources/views/layouts/footer.blade.php`](resources/views/layouts/footer.blade.php)). A menu model on top of [`Page`](app/Models/Page.php) lets marketing add a published page without a deploy.
- **Editable body copy on service pages.** Blogs use [`ContentBuilder`](app/Filament/Schemas/ContentBuilder.php). Pages, industries, and landing pages are template + Blade only (stated in the pages user guide). Block content on those types removes deploys for wording changes.
- **White paper gated PDF.** eBooks and case studies have `download_pdf` and download routes. [`WhitePaper`](app/Models/WhitePaper.php) and its controller do not. Same funnel as the other research assets.
- **Lead stages, owner, and notes.** The inbox is `new` / `spam` plus CSV export ([`LeadsTable`](app/Filament/Resources/Leads/Tables/LeadsTable.php)). A short pipeline keeps follow-up in the panel.
- **CRM webhook on new submissions.** [`SendLeadSubmissionNotification`](app/Jobs/SendLeadSubmissionNotification.php) only sends mail. A queued webhook per form (URL on form notification settings) feeds HubSpot, Salesforce, or Zapier with the same payload.
- **UTM on live leads.** [`LeadService`](app/Services/LeadService.php) stamps most forms as Organic / SEO. Old imports keep UTM; new `form_submissions` do not. Capture query params on the form and report them in visitor analytics.
- **SEO audit page.** [`SeoMetaSchema`](app/Filament/Schemas/SeoMetaSchema.php) is per record. There is no list of published URLs missing description, OG image, or accidentally set to `noindex`.
- **Site search.** Only the blog index searches (`BlogController` `?q=`). A search page over published titles and `BlockContent::toPlainText()` covers case studies, white papers, and service pages.
- **Wire up or remove `AiService`.** [`AiService`](app/Services/AiService.php) can draft meta title, description, and keywords, and nothing in Filament calls it. An “Suggest SEO” action on the SEO schema is the smallest useful version. If that is not wanted, drop the class and the README section so it is not treated as a live feature.
- **Editorial review status.** Authors can publish. A `pending_review` status (and optional revision snapshots) on the shared editorial base reduces accidental go-lives. [`BlogForm`](app/Filament/Resources/Blogs/Schemas/BlogForm.php) currently defaults status to published.

Lower priority: date-ranged cookie consent reports (overview is lifetime counters only), and extra landing-page fields without a new PHP form class per campaign.

---

## 3. Bugs and issues

### High

- **Maintenance mode lets guests through Livewire if `Referer` is the login URL.** [`PreventPublicAccessDuringMaintenance::allowsLivewire()`](app/Http/Middleware/PreventPublicAccessDuringMaintenance.php) (lines 80–87, 101–121) trusts the `Referer` header. [`MaintenanceModeTest`](tests/Feature/MaintenanceModeTest.php) (lines 297–309) expects a guest POST with that referer to pass the 503 and reach Livewire (`assertNotFound` on an empty payload, versus `assertServiceUnavailable` without the header). A client can spoof `Referer` and submit contact and lead forms while the site is “down.” **Fix:** allow Livewire during maintenance only for an authenticated panel user, a valid bypass cookie, or the login page’s own component — not a header.
- **Most public forms have no rate limit or honeypot.** Only [`LandingInquiryForm`](app/Livewire/Forms/LandingInquiryForm.php) uses `RateLimiter` (5/minute), a honeypot, and a timing check. [`ContactForm`](app/Livewire/Forms/ContactForm.php), [`LeadForm`](app/Livewire/Forms/LeadForm.php), download forms, and quote forms validate fields and optional reCAPTCHA only. **Fix:** share the landing-form abuse checks.
- **reCAPTCHA turns off when keys are empty.** [`HasReCaptcha`](app/Livewire/Concerns/HasReCaptcha.php) (lines 27–29) returns no rules if `secret_key` or `site_key` is missing, including in production. **Fix:** fail closed when `APP_ENV=production`.
- **Author-controlled HTML and JSON-LD are printed raw.** [`resources/views/layouts/app.blade.php`](resources/views/layouts/app.blade.php) (lines 107–114 and 149–150) outputs `json_ld` and `custom_head_code` with `{!! !!}`. Those fields are on the SEO schema editors can save. A `</script>` inside JSON-LD breaks out of the script tag. Global head/body snippets are the same pattern and are appropriate only for administrators (analytics tags). **Fix:** `json_encode` validated JSON-LD; restrict raw head snippets to administrators, or sanitize them.
- **Published pages stay cached for 10 minutes after edit.** [`PageRepository`](app/Repositories/PageRepository.php) uses `Cache::remember` for `page:home` and `page:{slug}`. [`LandingPage`](app/Models/LandingPage.php) and [`Newsletter`](app/Models/Newsletter.php) call `Cache::forget` on save. `Page` does not, and the same remember-without-forget pattern is on the industry, ebook, white paper, case study, article, and press release repositories. **Fix:** forget those keys on save, delete, and slug change (one observer).

### Medium

- **Visitor analytics loads unattributed page views into PHP.** [`VisitorAnalyticsService`](app/Services/Analytics/VisitorAnalyticsService.php) around the unattributed-path query uses `->get()` with no `GROUP BY` or limit. Dashboard memory grows with `page_views`. **Fix:** aggregate in SQL (`COUNT`, `COUNT(DISTINCT visitor_id)` by path).
- **Media library usage is a full-table `LIKE`.** [`MediaLibraryUsage`](app/Support/MediaLibrary/MediaLibraryUsage.php) scans editorial `content` columns with `LIKE` for every detail or delete check. **Fix:** record media ids when content is saved and query that index.
- **Lead mail can vanish.** [`SendLeadSubmissionNotification`](app/Jobs/SendLeadSubmissionNotification.php) returns with no log when no recipient is configured, and it ignores the constructor `$recipient` (always uses `FormRecipientResolver`). **Fix:** log a warning; honor `$recipient` or remove the argument.
- **SEO work hits disk on the public request.** [`SeoService`](app/Services/SeoService.php) calls `getimagesize()` and `file_get_contents()` on Blade templates, and swallows exceptions in `siteDefaults()` / JSON-LD with an empty fallback and no log. **Fix:** store image dimensions and reading time when content is saved; log the catch.
- **Blog index queries per category.** [`BlogService`](app/Services/BlogService.php) runs a count and a latest-row query for each root category. **Fix:** one grouped query.
- **Uploads are web-visible with MIME checks only.** The `media` disk in [`config/filesystems.php`](config/filesystems.php) is served from `/uploads`. [`MediaLibraryFileValidator`](app/Support/MediaLibrary/MediaLibraryFileValidator.php) checks extension and MIME. The repo has no rule that disables PHP in that directory. **Fix:** server config that refuses script execution under `uploads` (this is a deploy concern as well as code).
- **Maintenance bypass is a long-lived secret URL.** Visiting `/{secret}` sets `laravel_maintenance` ([`PreventPublicAccessDuringMaintenance`](app/Http/Middleware/PreventPublicAccessDuringMaintenance.php) lines 32–35). **Fix:** short TTL and rotate the secret when maintenance is turned off.
- **Signed preview links last 72 hours** ([`CmsPreviewService`](app/Services/CmsPreviewService.php)). Anyone with the URL sees unpublished content until expiry. **Fix:** shorter TTL, or require an admin session as well as the signature.
- **Session example is loose.** [`.env.example`](.env.example) sets `SESSION_ENCRYPT=false` and does not set `SESSION_SECURE_COOKIE`. [`config/session.php`](config/session.php) reads that env value. **Fix:** document production values (`SESSION_ENCRYPT=true`, `SESSION_SECURE_COOKIE=true`).
- **Telescope can run on staging** when `TELESCOPE_ENABLED` is true ([`config/telescope.php`](config/telescope.php)), gated only by administrator role. **Fix:** default off outside local.
- **Legacy super-admin emails ignore `role`.** [`User::isAdministrator()`](app/Models/User.php) is true for addresses in `CMS_LEGACY_SUPER_ADMIN_EMAILS`. **Fix:** keep that list empty in production.
- **Deploy does not migrate.** [`deploy.sh`](deploy.sh) ends by saying migrations were not run, and `composer install` uses `--no-scripts` (skips `package:discover`). **Fix:** an explicit, approved `php artisan migrate --force` step, and `php artisan package:discover` after install.
- **Cookie consent metrics skip CSRF.** [`bootstrap/app.php`](bootstrap/app.php) excepts `cookie-consent`. The route is throttled; a cross-site POST can still inflate counters. **Fix:** same-origin token or signed nonce.
- **`Lead.status` remains mass-assignable** (see section 1.5). Public code does not pass it today. **Fix:** remove it from `$fillable` before another caller uses `Lead::create($request)`.
- **Page views insert on the request.** [`PageViewTracker`](app/Services/Analytics/PageViewTracker.php) writes synchronously, and the default cache and queue stores are the database ([`config/cache.php`](config/cache.php), [`config/queue.php`](config/queue.php)). That stacks with `page_views` under load. **Fix:** queue the insert, or move cache/queue off the primary database when traffic grows. KPI queries also `count()` the whole `page_views` table; add a composite index on `(visited_at, visitor_id)` if those screens get slow.

### Low

- [`ContactController`](app/Http/Controllers/ContactController.php) is unused; contact is the CMS page `contact-us`.
- [`README.md`](README.md) still documents `/articles` and `/case-studies`; live routes use `/article/` and `/case-study/` ([`routes/web.php`](routes/web.php)). [`CHANGELOG.md`](CHANGELOG.md) is the Laravel skeleton, not this project.
- [`ContactForm`](app/Livewire/Forms/ContactForm.php) defaults `acceptedTerms` to true.
- [`ReCaptcha`](app/Rules/ReCaptcha.php) checks `success` and does not check v3 score or action.
- `playwright` is a production `dependency` in [`package.json`](package.json); the server deploy does not run npm (assets come from `public/build`).
- No Laravel Policy classes. Filament `canAccess` / `canViewAny` is the authorization model, and a few controllers repeat those checks by hand. That is consistent today and easy to miss on the next non-Filament route.
- [`WebsiteSettingsCacheTest`](tests/Feature/WebsiteSettingsCacheTest.php) does not assert cache behavior. There is no test that saving a page forgets `page:{slug}`.

### Not found

No unauthenticated admin bypass, no `$guarded = []`, no `.env` in git, no impersonation feature, and no `routes/api.php`. Raw SQL found in this review uses bindings or fixed fragments.

---

## 4. Prioritized next steps

1. **Stop the maintenance Livewire bypass** — do not trust `Referer` in [`PreventPublicAccessDuringMaintenance`](app/Http/Middleware/PreventPublicAccessDuringMaintenance.php). Update the existing test so a forged login referer still returns 503.
2. **Share form abuse protection** and **fail closed on reCAPTCHA in production** — extract the landing-page limiter, honeypot, and timing check; change [`HasReCaptcha`](app/Livewire/Concerns/HasReCaptcha.php).
3. **Bust content caches on save** for Page and the other repositories that `Cache::remember` without `Cache::forget`.
4. **Lock down raw SEO output** — JSON-encode `json_ld`; limit `custom_head_code` to administrators.
5. **Remove `status` from `Lead` fillable**; add the `(status, published_at)` indexes; unique `seo_meta` morph.
6. **Align `scopePublished`** on Page, Landing Page, Industry, and Newsletter with the editorial schedule rule (or rename the field so it is display-only).
7. **SQL-aggregate visitor analytics paths** and stop full-content `LIKE` scans in the media library before those tables get large.
8. **Log silent lead-mail skips**; fix or remove the unused job `$recipient`.
9. **Product gaps, in this order:** navigation, white paper downloads, UTM on leads, then CRM webhooks and in-panel page body editing.
10. **Housekeeping:** shared editorial trait, enums, factories, delete unused `Media` and `ContactController`, correct README routes, and confirm `/uploads` cannot execute PHP on the server.

This review did not change any files. Implementation should start only for the items you choose from the list above.
