---
name: Media usage indexing
overview: Fully resolve Media Library hot-path performance by indexing all library usage (Spatie copies on any model, editorial content embeds, legacy URL fields) via media_library_references, persisting library_media_id in block JSON where applicable, temporary LIKE fallback only until verify passes, then remove LIKE.
todos:
  - id: migration-model
    content: Add media_library_references migration (media_id FK, morph referencer, kind, unique + media_id index) + MediaLibraryReference model
    status: pending
  - id: sync-layers
    content: Spatie Media COPIED_FROM observer, editorial content/legacy URL sync, library_media_id normalization on save, PathIndex + scanner
    status: pending
  - id: usage-refactor
    content: MediaLibraryUsage reads single index query; LIKE only when !verified; delete legacy LIKE after verify flag
    status: pending
  - id: backfill-verify
    content: backfill-references (--apply) + verify-references (--strict sets verified flag); README deploy steps
    status: pending
  - id: tests
    content: MediaLibraryTest (Page copy, content URL, library_media_id, verify/no-LIKE); scanner unit tests
    status: pending
isProject: false
---

# Optimize Media Library usage tracking (revised)

## Investigation summary

### Block JSON does **not** store `library_media_id` today

- Image blocks persist `block_id`, optional manual `url`, `alt`, `caption` — see [`ContentBuilder`](app/Filament/Schemas/ContentBuilder.php) and [`image.blade.php`](resources/views/components/content-blocks/blocks/image.blade.php) (Spatie `content_blocks` media resolved by `block_id`, else `data.url`).
- Pick-from-library flows through [`MediaLibraryPicker`](app/Support/MediaLibrary/MediaLibraryPicker.php) / [`MediaLibraryCopier`](app/Support/MediaLibrary/MediaLibraryCopier.php), which only set Spatie `custom_properties.copied_from_media_id` on the **copy** — nothing is written into block JSON.
- **Conclusion:** ID-based content tracking is not reliable without new work. Implement `library_media_id` on block `data` (image + gallery blocks) and populate it on save from matching `content_blocks` media (`COPIED_FROM` + `block_id`). Optional backfill via the same normalization during backfill command saves (dry-run reports only) or on next editor save.

### Non-editorial models **can** use library files (via Spatie copies, not `content` LIKE)

| Model | How library assets attach | In today’s `LIKE` scan? | In today’s `copies()`? |
|-------|----------------------------|------------------------|-------------------------|
| `Page`, `Industry`, `LandingPage`, `Newsletter`, `Testimonial`, `WebsiteSetting` | `featured_*` / logo collections + Choose from library | No (no `content` column) | Yes |
| `SeoMeta` | `og_image`, `twitter_image` collections + picker | No | Yes |
| Editorial six | `content` JSON URL/path + `content_blocks` copies + legacy `featured_image` string (imports) | `content` only | Yes |
| `Blog`, etc. | Legacy `featured_image` URL string (WordPress) | **No** (gap today) | Only if Spatie copy exists |

[`MediaLibraryUsage::references()`](app/Support/MediaLibrary/MediaLibraryUsage.php) hot path = **`copies()` (1 Spatie query)** + **6× full-table `LIKE` on `content`**. Copies already cover `Page` / `SeoMeta` / etc.; the performance fix is eliminating `LIKE` while **not** narrowing protection.

**Conclusion:** Index **all** library relationships in one table:

1. **`copied_to`** — any `media` row whose `custom_properties->copied_from_media_id` points at a library file (Spatie observer; covers every model in [`MediaLibraryCatalog::ownerOptions()`](app/Support/MediaLibrary/MediaLibraryCatalog.php) that uses the picker).
2. **`referenced_in`** — editorial `content` embeds (JSON `library_media_id`, path/`url` parity with legacy `LIKE`) plus legacy URL strings on `featured_image` / `og_image` / `twitter_image` where present (closes import gap without new `LIKE` tables).

```mermaid
flowchart TB
  subgraph writes [Index writers]
    MediaObs[Media saved/deleted observer COPIED_FROM]
    BlockSave[HasBlockContent saved sync]
    SeoSave[SeoMeta saved legacy URL sync]
    Norm[Normalize library_media_id on blocks from Spatie]
  end
  subgraph store [media_library_references]
    Idx[(media_id + referencer + kind)]
  end
  subgraph read [Hot path delete/panel]
    Usage[MediaLibraryUsage::references]
    Query[Single WHERE media_id index]
    LikeTmp[legacy LIKE only if not verified]
  end
  MediaObs --> Idx
  BlockSave --> Norm --> Idx
  SeoSave --> Idx
  Usage --> Query
  Usage --> LikeTmp
```

## Target design

### 1. Table: `media_library_references`

| Column | Notes |
|--------|--------|
| `media_id` | FK → `media.id`, `cascadeOnDelete`, indexed |
| `referencer_type`, `referencer_id` | Morph (`withTrashed()` on read) |
| `kind` | `copied_to` \| `referenced_in` |
| Unique (`media_id`, `referencer_type`, `referencer_id`, `kind`) | One row per relationship |

Model: `App\Models\MediaLibraryReference`.

### 2. Write path (no unnecessary churn)

**A. Spatie `Media` observer** (registered once in [`AppServiceProvider`](app/Providers/AppServiceProvider.php))

- On create/update: if `custom_properties.copied_from_media_id` is set and source exists with `model_type = MediaLibrary`, upsert `copied_to` for `referencer` = `$media->model` (the owning record, e.g. `Page`, `SeoMeta`, `Blog`).
- On delete: remove rows for that copy’s `(library_media_id, referencer)` pair.
- Replaces repeated `copies()` queries in the hot path; keep public `copies()` for now as a thin wrapper over indexed data or the same Spatie query for compatibility until refactor settles.

**B. Editorial content sync** ([`HasBlockContent`](app/Models/Concerns/HasBlockContent.php) `saved`, after orphan `content_blocks` cleanup)

- **`library_media_id` normalization:** For each image/gallery block with `block_id`, if attached `content_blocks` media has `COPIED_FROM`, set `data.library_media_id` on the block when missing or stale (persist via `forceFill` + save only when changed — avoid infinite loops with a guard flag or `saveQuietly` for normalization-only writes documented in code).
- **`MediaLibraryContentScanner`** collects library IDs from:
  1. `data.library_media_id` on blocks (primary, O(blocks)).
  2. Path scan on `BlockContent::encode($content)` with **LIKE parity** (`str_contains` per library relative path from `MediaLibraryPathIndex`) for legacy imports / manual URLs.
  3. Legacy string columns when present on the model: `featured_image` (editorial six).
- `MediaLibraryReferenceSync::syncReferencedIn($model)` upserts/deletes `referenced_in` rows for that referencer.

**C. `SeoMeta` saved hook** — scan `og_image` / `twitter_image` string columns for library paths (same path index); upsert `referenced_in` with referencer = `SeoMeta` (preserve existing `describe()` “SEO on …” behavior).

**D. Referencer delete** — observer on models that can appear as referencers (editorial six, `SeoMeta`, and any model that receives `copied_to` rows): purge all reference rows for that morph id.

### 3. Read path: `MediaLibraryUsage`

- **`references($libraryMedia)`:** One query: `MediaLibraryReference::where('media_id', …)->with(['referencer' => fn ($q) => $q->withTrashed()])`, map `kind` → `Copied to` / `Referenced in` + existing `describe()` / edit URLs.
- **`detailHtml`:** Call `references()` once (fix duplicate call).
- **Temporary LIKE fallback (migration only):** If `MediaLibraryReferencesState::verified()` is **false**, union in `legacyContentReferences()` (current six-model `LIKE` loop, extracted unchanged). **Do not run LIKE once verified.**
- **After verification:** Delete `legacyContentReferences()` and all `LIKE` code in the same implementation (no permanent dual path). Runtime flag prevents false “unused” between deploy and verify.

State flags (cache keys, documented):

- `media_library.references_backfilled` — set by `media-library:backfill-references --apply`
- `media_library.references_verified` — set only by `media-library:verify-references` when comparison is clean

Until **verified**, treat delete safety as **index ∪ LIKE** (dedupe referencers) so nothing in production is marked deletable if either mechanism still sees it.

### 4. Backfill + verify (no false “unused”)

**`php artisan media-library:backfill-references`** (dry-run default; `--apply` writes)

1. Chunk all `media` with `custom_properties->copied_from_media_id` → `copied_to` rows (all models).
2. Chunk editorial six (`withTrashed()` where applicable): run normalization + scanner + `referenced_in` sync (same code as runtime).
3. Chunk `SeoMeta`: legacy OG/Twitter URL scan.
4. `--apply`: set `references_backfilled`; print counts per model/kind.

**`php artisan media-library:verify-references`** (required before LIKE removal in production)

- For every library `media` record (or sampled with `--full` default):
  - Compare `copied_to` index vs current `Media::where(copied_from)` referencers.
  - Compare `referenced_in` index vs `legacyContentReferences()` (LIKE) for editorial content.
- Report mismatches (missing index row / extra index row).
- **`--strict`:** exit non-zero on any mismatch; **do not** set verified.
- **`--strict --apply`:** only if zero mismatches → set `references_verified` and print confirmation that LIKE fallback is disabled.

**Deploy sequence** ([`README.md`](README.md) media section):

1. `php artisan migrate`
2. Deploy code (LIKE still active until verified)
3. `php artisan media-library:backfill-references --apply`
4. `php artisan media-library:verify-references --strict --apply`
5. Confirm panel/delete checks show expected usage (smoke test in admin)

If verify fails, fix scanner/observer, re-backfill, re-verify — **never** set verified with mismatches.

### 5. `library_media_id` in block JSON (in scope)

- Constant: e.g. `MediaLibraryUsage::LIBRARY_MEDIA_ID = 'library_media_id'` (parallel to `COPIED_FROM`).
- Written on save from Spatie `content_blocks` copies (not only at picker time — covers imports and backfill-on-save).
- Scanner trusts validated IDs (`Media` exists, `model_type === MediaLibrary::class`).
- Tests: after pick-from-library on a blog image block, saved content includes `library_media_id` matching source; delete protection uses index without path/LIKE when verified.

### 6. Tests

[`tests/Feature/MediaLibraryTest.php`](tests/Feature/MediaLibraryTest.php):

- Existing content URL + Page copy tests — assert reference rows + deletion rules unchanged pre-verify (with LIKE fallback off in test by setting verified + seeding index, or test both phases).
- `SeoMeta` / `Page` library pick → `copied_to` row, `canDelete` false on source without LIKE.
- Content update removes `referenced_in`; `library_media_id` normalization.
- `verify-references` command: fixture with known citation → zero mismatches.
- When `references_verified` true, `DB::listen` asserts no `content like` queries from `MediaLibraryUsage`.

Unit tests: `MediaLibraryContentScanner` (path parity, `library_media_id`, legacy `featured_image` string).

## Files to add

- `database/migrations/..._create_media_library_references_table.php`
- `app/Models/MediaLibraryReference.php`
- `app/Support/MediaLibrary/MediaLibraryReferencesState.php`
- `app/Support/MediaLibrary/MediaLibraryPathIndex.php`
- `app/Support/MediaLibrary/MediaLibraryContentScanner.php`
- `app/Support/MediaLibrary/MediaLibraryReferenceSync.php`
- `app/Observers/MediaLibraryReferenceMediaObserver.php` (Spatie `Media`)
- `app/Observers/MediaLibraryReferenceModelObserver.php` (referencer deleted)
- `app/Console/Commands/BackfillMediaLibraryReferencesCommand.php`
- `app/Console/Commands/VerifyMediaLibraryReferencesCommand.php`

## Files to change

- [`app/Support/MediaLibrary/MediaLibraryUsage.php`](app/Support/MediaLibrary/MediaLibraryUsage.php) — index read, conditional LIKE, remove LIKE when verified
- [`app/Models/Concerns/HasBlockContent.php`](app/Models/Concerns/HasBlockContent.php) — normalize `library_media_id`, sync references
- [`app/Providers/AppServiceProvider.php`](app/Providers/AppServiceProvider.php) — register observers
- [`app/Models/SeoMeta.php`](app/Models/SeoMeta.php) or `SeoMetaObserver` — legacy URL sync (extend existing [`SeoMetaObserver`](app/Observers/SeoMetaObserver.php) if minimal)
- [`tests/Feature/MediaLibraryTest.php`](tests/Feature/MediaLibraryTest.php)
- [`README.md`](README.md) — deploy/backfill/verify steps

## Removed from “out of scope”

- ~~`library_media_id` in block JSON~~ → **in scope** (save-time normalization + scanner).
- ~~Non-editorial models~~ → **in scope** via Spatie `copied_to` indexing (+ `SeoMeta` URL strings); no `content` `LIKE` on `Page` because none exists.
- ~~Permanent LIKE fallback~~ → **temporary only**; removed from codebase once `verify-references --strict --apply` succeeds.
- False “unused” → addressed by index ∪ LIKE pre-verify, parity scanner, and mandatory verify gate.

## Compatibility constraints

- Spatie Media Library + Filament picker unchanged; no disk/path_map changes.
- Public `MediaLibraryUsage` API and UI copy unchanged.
- Additive migration only; no data destruction.
- Normalization uses existing `COPIED_FROM` convention — no second source of truth beyond optional `library_media_id` mirror for fast scans.