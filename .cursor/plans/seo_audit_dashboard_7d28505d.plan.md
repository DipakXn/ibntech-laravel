---
name: SEO Audit Dashboard
overview: Add a read-only Filament page that audits published CMS content for missing meta descriptions, missing assigned Open Graph images, unexpected noindex, and missing or blank SEO titles, using the existing polymorphic seo_meta data without changing any content.
todos:
  - id: audit-query
    content: Add SeoAuditCatalog, SeoAuditIssue, SeoAuditQuery, and a non-persisted SeoAuditRecord union. Each row gets a unique audit_key, and morph filters use getMorphClass() rather than hardcoded type strings.
    status: completed
  - id: filament-page
    content: Add the administrator-only SEO audit Filament page, stats widget, issue table, filters, and edit links. Keep the widget off the main dashboard.
    status: completed
  - id: tests
    content: Cover unique audit keys, morph-class joins, issue detection, known thank-you noindex exceptions only, blank-title rules, OG assignment without file or URL checks, filters, authorization, and the guarantee that the page does not write SEO data.
    status: completed
isProject: false
---

# SEO Audit Dashboard

## Existing system

SEO is not stored on each content table. Every auditable type has `seoMeta(): MorphOne` to [`app/Models/SeoMeta.php`](app/Models/SeoMeta.php) (`metable_type` + `metable_id`). There is no `HasSeo` trait. Filament edits those fields through [`app/Filament/Schemas/SeoMetaSchema.php`](app/Filament/Schemas/SeoMetaSchema.php) via `->relationship('seoMeta')`. [`app/Services/SeoService.php`](app/Services/SeoService.php) only resolves output; it does not persist titles, descriptions, or images. [`app/Observers/SeoMetaObserver.php`](app/Observers/SeoMetaObserver.php) guards JSON-LD and custom head code. [`app/Observers/SeoMetableComputedMetadataObserver.php`](app/Observers/SeoMetableComputedMetadataObserver.php) refreshes reading time only. Neither observer generates SEO titles or descriptions.

The SEO title column is `meta_title` (string, nullable, Filament `maxLength(255)`, not required). There is no `seo_title` column and no rule that marks a title invalid by length, uniqueness, or keyword use. The 60-character snippet preview in `SeoMetaSchema` is display-only. `SeoService` treats a null or empty `meta_title` as absent (`?:`) and then falls back to the content title, then the site default. Whitespace-only values are not trimmed on that path, so a blank-looking title can still be stored and emitted.

`meta_description` is a nullable text column with no length rule. An empty value falls back to `WebsiteSetting.default_meta_description` at render time. That fallback is not an assigned description.

An assigned Open Graph image is either a file in the Spatie `og_image` collection on the `SeoMeta` row (`singleFile()`) or a non-empty legacy `seo_meta.og_image` string. [`SeoService::resolveOgImageSource()`](app/Services/SeoService.php) only uses the parent `featured_image` and `WebsiteSetting` `default_og_image` after those two are missing. Twitter images are separate.

Indexing is `robots_index` (`index` or `noindex`, default `index`) plus optional `custom_meta_robots`. On the public page, a non-empty `custom_meta_robots` replaces the built robots string (`custom_meta_robots ?: $robots`). [`app/Support/Sitemap/SitemapEligibility.php`](app/Support/Sitemap/SitemapEligibility.php) also treats `robots_index = noindex` as a sitemap exclusion even when a custom robots string does not contain `noindex`. The audit will follow the rendered rule, because that is what the page emits.

A unique index `seo_meta_metable_unique` on `(metable_type, metable_id)` was added in [`database/migrations/2026_12_16_000001_add_unique_metable_index_to_seo_meta_table.php`](database/migrations/2026_12_16_000001_add_unique_metable_index_to_seo_meta_table.php). The audit will still join the latest `seo_meta.id` per parent so a leftover duplicate cannot double-count a record. It will not merge or delete rows.

### Polymorphic types

There is no `Relation::morphMap()` or `Relation::enforceMorphMap()` in the app. Existing queries and tests store fully qualified class names: `metable_type` is the content model class (`Page::class`, `Blog::class`, and the other eight), and Spatie `media.model_type` for an Open Graph file is `SeoMeta::class` (see [`app/Support/Seo/SeoMetaDuplicateResolver.php`](app/Support/Seo/SeoMetaDuplicateResolver.php)). Implementation still must not paste those class strings into SQL. Each union branch resolves the parent type with `(new $model)->getMorphClass()` and the media owner with `(new SeoMeta)->getMorphClass()`, so a later morph map or alias is picked up without changing the audit.

### Published content in scope

All of these use `title`, soft deletes via `SoftDeletesContent`, and `seoMeta()`. Trashed rows stay out because of the soft-delete global scope.

Editorial types use [`PublishesOnSchedule::scopePublished()`](app/Models/Concerns/PublishesOnSchedule.php): `status = published` and `published_at` is null or already due. Draft and scheduled rows are excluded.

- Blog — [`app/Models/Blog.php`](app/Models/Blog.php) — [`BlogResource`](app/Filament/Resources/Blogs/BlogResource.php) — `/admin/blogs/{id}/edit`
- Article — [`app/Models/Article.php`](app/Models/Article.php) — [`ArticleResource`](app/Filament/Resources/Articles/ArticleResource.php) — `/admin/articles/{id}/edit`
- Case study — [`app/Models/CaseStudy.php`](app/Models/CaseStudy.php) — [`CaseStudyResource`](app/Filament/Resources/CaseStudies/CaseStudyResource.php) — `/admin/case-studies/{id}/edit`
- eBook — [`app/Models/Ebook.php`](app/Models/Ebook.php) — [`EbookResource`](app/Filament/Resources/Ebooks/EbookResource.php) — `/admin/ebooks/{id}/edit`
- Press release — [`app/Models/PressRelease.php`](app/Models/PressRelease.php) — [`PressReleaseResource`](app/Filament/Resources/PressReleases/PressReleaseResource.php) — `/admin/press-releases/{id}/edit`
- White paper — [`app/Models/WhitePaper.php`](app/Models/WhitePaper.php) — [`WhitePaperResource`](app/Filament/Resources/WhitePapers/WhitePaperResource.php) — `/admin/white-papers/{id}/edit`

Template types use `scopePublished()` as `status = published` only:

- Page — [`app/Models/Page.php`](app/Models/Page.php) — [`PageResource`](app/Filament/Resources/Pages/PageResource.php) — `/admin/pages/{id}/edit`
- Industry — [`app/Models/Industry.php`](app/Models/Industry.php) — [`IndustryResource`](app/Filament/Resources/Industries/IndustryResource.php) — `/admin/industries/{id}/edit`
- Landing page — [`app/Models/LandingPage.php`](app/Models/LandingPage.php) — [`LandingPageResource`](app/Filament/Resources/LandingPages/LandingPageResource.php) — `/admin/landing-pages/{id}/edit`
- Newsletter — [`app/Models/Newsletter.php`](app/Models/Newsletter.php) — [`NewsletterResource`](app/Filament/Resources/Newsletters/NewsletterResource.php) — `/admin/newsletters/{id}/edit`

Out of scope: Media Library (`Spatie\MediaLibrary\MediaCollections\Models\Media` and [`MediaLibraryResource`](app/Filament/Resources/MediaLibrary/MediaLibraryResource.php)), categories, testimonials, leads, redirects, users, and website settings. Blog categories have public URLs but no `seoMeta()` row, so they are not part of this audit. Static hubs are routes, not content records.

```mermaid
flowchart LR
  published[Published content] --> seoMeta[seo_meta morph]
  seoMeta --> checks[Read-only issue checks]
  mediaOg[media collection og_image] --> checks
  checks --> page[Filament SEO audit page]
  page --> edit[Existing resource edit URL]
```

## Issue rules

Checks run in SQL against published rows. A missing `seo_meta` row counts as missing description, missing OG image, and missing SEO title. It does not count as noindex, because robots then come from site defaults rather than a content setting. Site-default description, site-default OG image, and featured image do not clear a missing-field issue.

- **Missing meta description.** No `seo_meta` row, or `meta_description` is null, empty, or whitespace after `TRIM`.
- **Missing Open Graph image.** This checks assignment only. It does not check that a file exists on disk, that a path resolves, or that an external URL responds. Assigned means a `media` row exists for that `seo_meta` id in the `og_image` collection, using `SeoMeta::getMorphClass()` as `model_type`, or `seo_meta.og_image` is non-blank after `TRIM`. A media row with a missing file, and a non-empty `og_image` string that is a broken or external URL, both count as assigned. Featured image and the website default OG image stay fallbacks and do not count as assigned. Do not call `getFirstMediaUrl()`, `file_exists`, or HTTP checks.
- **Unexpected noindex.** The rendered robots directive contains `noindex`: a non-empty `custom_meta_robots` matches `\bnoindex\b` (case-insensitive, same pattern as sitemap eligibility), or `custom_meta_robots` is blank and `robots_index` is `noindex`. The thank-you exemption applies only to this issue, and only to known intentional thank-you records:
  - Landing pages where [`LandingPage::isThankYouPage()`](app/Models/LandingPage.php) is true (`slug` is exactly `thank-you`, or the slug ends with `-thank-you`). That helper is the CMS rule already used to keep those landing pages out of the sitemap. Do not apply this suffix rule to pages or to any other content type.
  - Pages whose `slug` is one of the explicit confirmation pages in [`ThankYouPagesTest::thankYouPages()`](tests/Feature/ThankYouPagesTest.php): `thank-you`, `thank-you-brochures-download`, `thank-you-download`, `thank-you-free-trial`, `thank-you-for-ap-ar-management`, `thank-you-for-construction-services-consultation`, `thank-you-for-free-trail`, `thank-you-for-ipa`, `thank-you-for-bookkeeping`, `thank-you-for-cloud`, `thank-you-for-cybersecurity`, `thank-you-for-payroll-service`, and `thank-you-for-tax-preparation`. Store that list on the catalog. Do not use a `thank-you%` prefix, a template prefix, or a title match. A page slug that merely starts with `thank-you` and is not in this list is still unexpected noindex.
  - Blogs, articles, case studies, eBooks, press releases, white papers, industries, and newsletters are never exempt, including when their slug contains `thank-you`.
  Exempt records are still audited for the other three issues.
- **Missing or invalid SEO title.** One issue, with a specific label per row. **Missing SEO title** when there is no `seo_meta` row or `meta_title` is null. **Invalid SEO title** means only that the stored `meta_title` is present but blank or whitespace-only after `TRIM`. Do not add title-length checks, including the 60-character snippet preview or the 255-character column limit. Do not add duplicate-title checks, and do not flag a title because it matches the content title or another record. A long title and a title reused on two published records are valid for this audit.

A record with several issues appears once. Each issue is labeled on that row. Summary counters count records per issue, so one record can increment more than one counter. A separate counter counts published records that have at least one issue.

## Filament page

Add a discovered page [`app/Filament/Pages/SeoAudit.php`](app/Filament/Pages/SeoAudit.php), following [`app/Filament/Pages/WebsiteHealth.php`](app/Filament/Pages/WebsiteHealth.php) and [`app/Filament/Pages/VisitorAnalytics.php`](app/Filament/Pages/VisitorAnalytics.php):

- Navigation group **Content**, label **SEO audit**, slug `seo-audit`, sort after the content resources.
- `canAccess()` is administrators only (`User::isAdministrator()`), same gate as pages, industries, landing pages, and newsletters. Authors keep editing SEO on their own resources; this page covers content they cannot open.
- Subheading states that the page only lists issues and does not change SEO or content.
- Full content width. No create, save, generate, or bulk actions.
- Header widgets from a new [`app/Filament/Widgets/SeoAuditOverviewWidget.php`](app/Filament/Widgets/SeoAuditOverviewWidget.php) extending `StatsOverviewWidget`, styled like [`app/Filament/Widgets/ContentOverviewWidget.php`](app/Filament/Widgets/ContentOverviewWidget.php). Set `$isDiscovered = false` so it does not appear on the main control center. Stats: published total, records with issues, and one stat per issue. Each issue stat links into the table with that issue filter applied.
- The page implements Filament `HasTable` + `InteractsWithTable`.

Table columns:

- Content type
- Title
- Issues, as separate badges (Missing meta description, Missing Open Graph image, Unexpected noindex, Missing SEO title, Invalid SEO title)
- Edit action using the existing resource URL, for example `BlogResource::getUrl('edit', ['record' => $id])`

Filters:

- Content type (the 10 types above, plus All)
- SEO issue (the four checks, plus Any issue)

Default view is records with at least one issue. Search matches title. Default sort is content type, then title. Pagination uses Filament’s standard page size. The table is not editable.

## Query layer

New read-only code, no changes to `SeoMeta`, `SeoService`, forms, observers, or content models:

- [`app/Support/Seo/SeoAuditCatalog.php`](app/Support/Seo/SeoAuditCatalog.php) — the 10 types: stable type key, model class, label, resource class, published constraints, and the thank-you predicate only for landing pages and the explicit page slug list.
- [`app/Support/Seo/SeoAuditIssue.php`](app/Support/Seo/SeoAuditIssue.php) — issue keys and badge labels.
- [`app/Support/Seo/SeoAuditQuery.php`](app/Support/Seo/SeoAuditQuery.php) — builds one `UNION ALL` of published rows. Each branch selects `audit_key` as `{type}:{id}` (for example `blog:15` and `page:15`). The type key is the catalog key, not the morph class, so the same numeric id on two content tables cannot collide in Filament. The content primary key is unique inside each table, so the composite key is unique across the union. Each branch left-joins the latest `seo_meta` row for `(getMorphClass(), id)` and checks OG assignment with `EXISTS` on `media`. It selects boolean issue flags and does not call `SeoService` per row.
- [`app/Models/SeoAuditRecord.php`](app/Models/SeoAuditRecord.php) — non-persisted Eloquent model whose query is `fromSub()` of that union, so the Filament table can filter, search, and paginate in SQL. Set `$primaryKey` to `audit_key`, `$incrementing` to false, and `$keyType` to `string`. Filament must use that key for row identity (`getTableRecordKey()`). No migration and no database view. The model must not implement creating, updating, or deleting.

Summary stats use the same union with conditional `SUM`s, so counts and the table cannot drift. Query the union twice per request (aggregate plus the current page), not once per content model in PHP.

Performance:

- Published filters use existing `status` / `published_at` columns and the soft-delete scope.
- The morph lookup uses the existing `(metable_type, metable_id)` index.
- OG checks use Spatie’s `media` morph index (`model_type`, `model_id`) plus `collection_name`. The `model_type` binding is `SeoMeta::getMorphClass()`. Do not add an index unless a local `EXPLAIN` shows that predicate is scanning. If it is, add one additive non-unique index in a new migration only.
- Do not eager-load models, call `getFirstMediaUrl()`, stat files, or request image URLs. Assignment is a database predicate only.
- Do not cache results across requests; editors need to see a fix after they save the content form and return.

Nothing in this page calls `save`, `update`, `delete`, media uploads, or the existing backfill commands.

## Tests

Add [`tests/Feature/SeoAuditPageTest.php`](tests/Feature/SeoAuditPageTest.php) and [`tests/Unit/SeoAuditQueryTest.php`](tests/Unit/SeoAuditQueryTest.php) with the existing `RefreshDatabase` style:

- A published blog with a blank description, no assigned OG image, and a whitespace `meta_title` appears once. Its `audit_key` is `blog:{id}`. A page with the same numeric id has `page:{id}`, and both can appear together without a Filament key collision. A featured image and a website default OG image do not clear the OG issue.
- A `media` row in `og_image`, or a non-empty `seo_meta.og_image` string, clears the OG issue even when the file is absent from disk or the string is an external URL. The test must not touch the filesystem or the network for that assertion.
- A title longer than 60 characters, and the same title on two published records, is not an invalid SEO title.
- A published record with an assigned OG image, a description, a non-blank `meta_title`, and `robots_index = index` does not appear in the default list.
- Draft, scheduled, future `published_at`, and soft-deleted records are excluded. A published page with only `status = published` is included.
- `robots_index = noindex` with an empty custom robots string is unexpected noindex. `custom_meta_robots` containing `noindex` is unexpected noindex. A custom robots string of `index, follow` does not flag `robots_index = noindex`, because that string is what the page renders.
- A thank-you landing page (`isThankYouPage()`) and a page whose slug is in the explicit thank-you list are omitted from the noindex count, and still appear when the description is missing. A page slug that only starts with `thank-you` and is not in that list is unexpected noindex. A blog whose slug is `thank-you` is unexpected noindex. No other content type is exempt.
- A record with no `seo_meta` row is missing description, OG image, and SEO title, and is not noindex.
- Content-type and issue filters restrict the table. The edit URL for a blog is `/admin/blogs/{id}/edit`.
- An author receives 403. An administrator can open the page.
- Opening the page does not insert or update `seo_meta` or `media`.

After implementation, open `/admin/seo-audit` in the browser as an administrator, confirm the summary counts, apply each filter, and follow one edit link into the existing resource without saving.
