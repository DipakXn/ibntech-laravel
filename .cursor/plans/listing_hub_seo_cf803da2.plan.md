---
name: Listing hub SEO
overview: Let admins edit SEO for the main listing pages from Content → Pages, keep today’s public tags until someone changes them, warn on delete and restore, and leave other modules unchanged.
todos:
  - id: hub-registry-resolver
    content: Add listing-hub registry and SEO resolver with field-by-field hardcoded fallback and pagination overlays
    status: completed
  - id: wire-listing-controllers
    content: Use the resolver in blog, article, case-study, ebook, white paper, and press release listing controllers
    status: completed
  - id: seed-current-seo
    content: Add a dry-run-by-default command that creates missing hub Pages by slug and fills empty SEO with today's public values
    status: completed
  - id: allow-hub-edit
    content: Allow existing listing-hub Pages to save, lock slugs, skip Blade/CSS publish checks, simplify the form, and show a prominent draft notice
    status: completed
  - id: admin-discovery
    content: Add Listing SEO labels, Edit listing SEO toolbar links, and live-listing preview for hub Pages
    status: completed
  - id: cache-invalidation
    content: Clear Page and sitemap cache when listing hub SEO is saved, trashed, restored, or deleted
    status: completed
  - id: delete-restore-warning
    content: Show listing-hub warnings on trash, permanent delete, restore, and bulk actions
    status: completed
  - id: protect-other-modules
    content: Keep CPT details, normal pages, redirects, and listing templates unchanged; keep draft hub URLs in the sitemap
    status: completed
  - id: tests-and-verify
    content: Add regression tests and verify admin save, draft notice, and public listing SEO in the browser
    status: completed
  - id: explain-and-docs
    content: Update the user guide and explain the finished behavior in simple language
    status: completed
isProject: false
---

# Listing page SEO in admin

## Simple idea

The listing pages (`/ebook/`, `/blog/`, `/article/`, `/case-study/`, `/whitepapers/`, `/pressrelease/`) keep their current templates and lists. Each listing gets a matching **Page** record used only for SEO. Editors change meta title, description, social tags, and similar fields in admin. The public listing then reads those fields.

If a listing Page is missing, unpublished, or a given SEO field is empty, that field keeps using the **current hardcoded listing SEO**. Live tags stay the same until someone publishes a change.

```mermaid
flowchart LR
  visitor["Visitor opens /ebook/"] --> listing["Ebook listing template"]
  listing --> hub{"Published listing Page?"}
  hub -->|Yes| merge["Use filled Page SEO fields"]
  hub -->|No| fallback["Use current hardcoded SEO"]
  merge --> emptyFields["Empty fields keep hardcoded listing SEO"]
```

## Current facts this plan uses

- Live `/ebook/` SEO today is hardcoded, for example title `eBooks | IBN Technologies` and OG title `eBooks`. There is no JSON-LD on that listing.
- Local DB already has listing Pages: `ebook` (id 99, **draft**), `article`, `pressrelease`, `whitepapers`. Their `seo_meta` rows exist but titles/descriptions are empty. Production ids may differ, so all hub logic keys off **slug**, never a hardcoded id.
- `blog` and `case-study` have no Page rows yet.
- Saving the ebook listing Page fails because `ebook` is a reserved slug in [`app/Support/ContentTemplates/ContentTemplateKind.php`](app/Support/ContentTemplates/ContentTemplateKind.php).
- Listing HTML is served by CPT controllers, not `PageController`. Catch-all `/{slug}` already excludes these slugs.
- Published Pages are cached by slug in [`app/Repositories/PageRepository.php`](app/Repositories/PageRepository.php). [`app/Observers/PublicContentCacheObserver.php`](app/Observers/PublicContentCacheObserver.php) clears that cache when the Page itself is saved, trashed, or restored. [`app/Observers/SeoMetaObserver.php`](app/Observers/SeoMetaObserver.php) currently does not clear the parent Page cache when only SEO fields change.

## Scope

In scope:

- `/blog/`, `/article/`, `/case-study/`, `/ebook/`, `/whitepapers/`, `/pressrelease/`
- Paginated listing URLs such as `/ebook/page/2/`
- `/blog/?q=` search listing, which keeps using the blog listing SEO

Out of scope:

- Individual CPT records (each ebook, article, and so on already have their own SEO)
- Blog category archives
- `/newsletter/` and `/lp/` indexes
- Changing listing Blade/CSS or CPT routes

## 1. Registry and SEO resolver

Add a listing-hub registry keyed by the existing reserved slugs:

- `blog` → `/blog/`
- `article` → `/article/`
- `case-study` → `/case-study/`
- `ebook` → `/ebook/`
- `whitepapers` → `/whitepapers/`
- `pressrelease` → `/pressrelease/`

Add a resolver used by listing controllers:

1. Load the published Page for that slug, with `seoMeta`.
2. Start from the current hardcoded listing SEO for that URL.
3. Overlay only the Page SEO fields that are actually filled.
4. Keep listing behavior that must stay the same: canonical URL, `link_prev` / `link_next`, and page-2+ title suffix (` - Page N`).
5. If the Page is missing or draft, use the current hardcoded `setCurrent()` / `setPathPaginatedSeo()` values in full.

Empty Page SEO fields must **not** fall through to generic Website Settings defaults. Example: if an editor fills only meta title, description, OG tags, and robots stay at today’s listing values.

Do **not** auto-generate Page JSON-LD for listings. Today those URLs have none. Only output JSON-LD if an editor later stores it on the listing Page.

Wire this into:

- [`app/Http/Controllers/BlogController.php`](app/Http/Controllers/BlogController.php)
- [`app/Http/Controllers/ArticleController.php`](app/Http/Controllers/ArticleController.php)
- [`app/Http/Controllers/CaseStudyController.php`](app/Http/Controllers/CaseStudyController.php)
- [`app/Http/Controllers/EbookController.php`](app/Http/Controllers/EbookController.php)
- [`app/Http/Controllers/WhitePaperController.php`](app/Http/Controllers/WhitePaperController.php)
- [`app/Http/Controllers/PressReleaseController.php`](app/Http/Controllers/PressReleaseController.php)

Leave CPT detail pages (`/ebook/{slug}/` and similar) on their existing `setCurrentForModel()` path.

## 2. Keep current SEO the same

Add a re-runnable Artisan command, following the existing backfill style in [`app/Console/Commands/BackfillPageSeoMetadataCommand.php`](app/Console/Commands/BackfillPageSeoMetadataCommand.php):

- Dry-run by default; write only with `--apply`.
- Identify hubs by slug, not page id.
- Create missing hub Pages for `blog` and `case-study` only if those slugs do not already exist. Do not scaffold Blade/CSS files for them.
- For each hub Page, fill empty SEO fields with the exact current public values:
  - meta title, including ` | ` plus current `config('app.name')`
  - meta description
  - OG/Twitter title without the site-name suffix, matching today (`eBooks`, `Blog`, `Articles`, and so on)
  - OG/Twitter description matching the current meta description
- Never overwrite a non-empty SEO field.
- Do not change listing Page titles, templates, or status except when creating a missing hub. Existing `ebook` stays draft until an editor publishes it. While it is draft, `/ebook/` keeps today’s hardcoded SEO.

No `migrate:fresh`, wipe, or destructive migration. After `--apply`, publishing a hub with the seeded values must produce the same public tags as today.

Document that deploy should run this command after the code is live, the same way other content backfills are run.

## 3. Make listing Pages editable without breaking reserved-slug rules

Keep reserved slugs blocked for **new** Pages.

Allow save/publish only for an **existing** listing-hub Page whose slug is unchanged:

- Skip the reserved-slug error for that existing hub slug in [`app/Rules/ContentTemplateSlug.php`](app/Rules/ContentTemplateSlug.php), [`app/Filament/Concerns/GuardsPublishedContentTemplate.php`](app/Filament/Concerns/GuardsPublishedContentTemplate.php), and related save checks.
- Make the slug field read-only on listing hubs so `/ebook/` cannot be renamed into a 301 that would fight the listing route.
- Do not require Blade/CSS to publish a listing hub. Those records do not render the public listing.
- Treat listing hubs as SEO records in the Pages form ([`app/Filament/Resources/Pages/Schemas/PageForm.php`](app/Filament/Resources/Pages/Schemas/PageForm.php)):
  - Hide or de-emphasize Template, Blade, and CSS.
  - Show a short note: this record controls SEO for the listing URL; the list layout stays in the module template.
  - If the hub is draft, show a **prominent draft notice**: the listing is live, but it still uses the built-in SEO until this Page is published.

On create, `blog`, `ebook`, and the other reserved slugs stay rejected.

## 4. Find listing SEO in admin

Editors currently open **Content → Ebooks** for `/ebook/`, not **Content → Pages**. Make listing SEO easy to find:

- Add a **Listing SEO** label on those rows in [`app/Filament/Resources/Pages/Tables/PagesTable.php`](app/Filament/Resources/Pages/Tables/PagesTable.php). Blade/CSS availability badges can show as not applicable for hubs.
- On public listing URLs, keep the existing **Manage eBooks** / similar toolbar action in [`app/Support/AdminToolbar/AdminToolbar.php`](app/Support/AdminToolbar/AdminToolbar.php), and add a second **Edit listing SEO** link to the matching hub Page edit screen.
- Preview on a listing hub opens the live listing URL, not the empty `pages/ebook.blade.php`. Update [`app/Filament/Actions/PreviewAction.php`](app/Filament/Actions/PreviewAction.php) for hub Pages only.

## 5. Clear cache when listing SEO changes

When a listing hub Page or its SEO is saved, trashed, restored, or permanently deleted:

- Forget the Page cache key for that slug (`page:ebook`, and so on).
- Forget the pages sitemap cache if hub sitemap eligibility can change.

Extend cache clearing so a SeoMeta save on a Page also forgets that Page’s public cache. That keeps listing SEO, and normal Page SEO, from staying stale after an SEO-only save.

## 6. Warning before delete and restore

If anyone tries to move a listing Page to trash, delete it permanently, restore it, or include it in a bulk trash/delete/restore:

- Trash/delete warning example: this Page stores SEO for `/ebook/`. The listing itself will stay online. If this record is removed, the listing will fall back to the built-in SEO until the Page is restored.
- Restore warning example: restoring this Page will use its SEO on `/ebook/` again.
- Keep the existing Blade/CSS note used by other Pages.
- Do **not** hard-block delete. After delete, the public listing must keep working and use the current hardcoded SEO fallback.

Apply this on:

- [`app/Filament/Actions/MoveToTrashAction.php`](app/Filament/Actions/MoveToTrashAction.php)
- [`app/Filament/Actions/ForceDeleteContentAction.php`](app/Filament/Actions/ForceDeleteContentAction.php)
- [`app/Filament/Actions/RestoreContentAction.php`](app/Filament/Actions/RestoreContentAction.php)
- [`app/Filament/Tables/ContentBulkActions.php`](app/Filament/Tables/ContentBulkActions.php)
- [`app/Filament/Support/ContentTemplateDeleteCopy.php`](app/Filament/Support/ContentTemplateDeleteCopy.php)

Normal Pages keep the current delete and restore copy.

## 7. Protect other modules

These stay unchanged unless a listing-hub check is required:

- CPT modules, detail SEO, downloads, categories, search, forms
- Normal CMS pages, home page, industries, landing pages, newsletters
- Redirect observer: listing slugs stay locked, so publishing or saving a hub cannot create `/ebook/` → `/something/`
- Sitemap listing-hub URLs stay in `page-sitemap.xml` while the hub Page is missing or draft. Do not drop `/ebook/` just because page `ebook` is draft. Drop a listing hub from the sitemap only when a **published** hub Page is set to `noindex`, has sitemap inclusion turned off, or otherwise fails the same eligibility checks used for home. Implement that in [`app/Services/Sitemap/SitemapUrlCollector.php`](app/Services/Sitemap/SitemapUrlCollector.php) without treating an unpublished hub Page as a reason to omit the listing URL.
- Listing templates and CPT routes stay as they are.

## 8. Tests and verification

Add/adjust tests so that:

- `/ebook/` and the other listings still return today’s title, description, OG tags, canonical, and pagination tags when hub SEO is empty or unpublished
- After hub SEO is published, filled fields come from admin, empty fields keep today’s listing values, and page 2 still appends `Page N` plus prev/next
- Existing hub Pages can be saved; creating a new Page with slug `ebook` is still rejected
- Trash, delete, and restore confirmations include the listing-hub warning
- Saving hub SEO clears the Page cache and the public listing shows the new tags
- A draft hub shows the prominent draft notice
- A normal Page, an ebook detail page, and sitemap hub URLs still behave as before
- The backfill command is dry-run by default and does not overwrite filled SEO

Then run the related PHPUnit files, including listing pagination, sitemap, reserved-slug, page edit, and admin toolbar tests.

Browser check after implementation:

- Open the ebook listing Page edit screen by slug `ebook`, save SEO, confirm no reserved-slug error
- Confirm the draft notice is visible while that Page is draft, and `/ebook/` still uses today’s tags
- Publish it and confirm `/ebook/` uses the saved SEO
- Confirm `/ebook/` still lists ebooks
- Confirm trash and restore on that Page show the listing-hub warnings
- Confirm the listing toolbar offers both Manage eBooks and Edit listing SEO
- Spot-check `/blog/`, one CPT detail page, and one normal CMS page

## 9. Explain the result in simple language

After the code is in place, explain:

- Where to edit listing SEO
- What stays in code (the listing layout)
- What the draft notice means
- What happens if a listing Page is deleted or restored
- That current public SEO stays the same until someone publishes a change

Also update [`resources/user-guide/modules/06-pages-industries-landing-newsletters.md`](resources/user-guide/modules/06-pages-industries-landing-newsletters.md) and [`resources/user-guide/workflows/02-seo-metadata.md`](resources/user-guide/workflows/02-seo-metadata.md) with the listing-hub SEO steps, draft notice, and delete/restore warnings.
