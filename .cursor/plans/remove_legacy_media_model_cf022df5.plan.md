---
name: Remove legacy Media model
overview: "`App\\Models\\Media` is a pre-Spatie Eloquent stub with no references in application code. Spatie owns the `media` table via `Spatie\\MediaLibrary\\MediaCollections\\Models\\Media`. Safe cleanup is limited to deleting the dead model and updating docs—not dropping the table or legacy columns."
todos:
  - id: verify-no-references
    content: Re-grep for App\Models\Media / use App\Models\Media before delete
    status: pending
  - id: delete-legacy-model
    content: Delete app/Models/Media.php
    status: pending
  - id: update-docs
    content: Adjust config/media-library.php comment + README model tree
    status: pending
  - id: run-media-tests
    content: Run MediaLibrary + related feature/unit tests after removal
    status: pending
isProject: false
---

# Remove unused `App\Models\Media`

## Findings: two different `Media` classes

| | **Legacy (unused)** | **Active (Spatie)** |
|---|---|---|
| Class | [`app/Models/Media.php`](app/Models/Media.php) | `Spatie\MediaLibrary\MediaCollections\Models\Media` |
| Table | `media` (default Eloquent table name) | Same `media` table |
| Morph | `mediable()` → `mediable_type` / `mediable_id` | `model()` → `model_type` / `model_id` |
| Fields | `disk`, `path`, `title`, `alt_text`, `mime_type` | Spatie columns (`uuid`, `collection_name`, `file_name`, `custom_properties`, etc.) |
| Config | Not registered | [`config/media-library.php`](config/media-library.php) → `'media_model' => Media::class` (Spatie import) |

Legacy model (entire file):

```9:27:app/Models/Media.php
class Media extends Model
{
    protected $fillable = [
        'disk', 'path', 'title', 'alt_text', 'mime_type',
    ];

    public function mediable(): MorphTo
    {
        return $this->morphTo();
    }
    // ...
}
```

Spatie is wired everywhere that matters: `HasMedia` / `InteractsWithMedia` on [`Blog`](app/Models/Blog.php), [`Page`](app/Models/Page.php), [`MediaLibrary`](app/Models/MediaLibrary.php), etc.; Filament [`MediaLibraryResource`](app/Filament/Resources/MediaLibrary/MediaLibraryResource.php) uses `protected static ?string $model = Media::class` with **Spatie’s** import; observers and catalog code resolve `config('media-library.media_model')` in [`AppServiceProvider`](app/Providers/AppServiceProvider.php).

**Usage audit:** No `use App\Models\Media` (or equivalent) anywhere in PHP/tests. Grep hits for `Media` are overwhelmingly `use Spatie\MediaLibrary\MediaCollections\Models\Media`. The only other mentions of the legacy class are documentation: comment in [`config/media-library.php`](config/media-library.php) (lines 41–43) and [`.cursor/plans/cms_review_report_fb0545d6.plan.md`](.cursor/plans/cms_review_report_fb0545d6.plan.md).

**Conclusion:** The legacy Eloquent class is dead code. Removing it does **not** affect Spatie, uploads, or `media` rows.

---

## Legacy `media` table vs. this model

The database story is separate from the unused model:

```mermaid
flowchart LR
  subgraph history [Schema evolution]
    M1["2026_04_15 create_media_table\nmediable + path metadata"]
    M2["2026_04_23 update_media_for_spatie\nmodel_* + Spatie columns"]
    M3["2026_04_23 nullable mediable/path"]
  end
  M1 --> M2 --> M3
  subgraph runtime [Runtime today]
    SpatieMedia["Spatie Media model"]
    LegacyBridge["LegacyMediaColumns::register"]
    Table["media table"]
  end
  SpatieMedia --> Table
  LegacyBridge -->|"on creating: copy model_* → mediable_*, file_name → path"| Table
```

- **Original table** ([`database/migrations/2026_04_15_000170_create_media_table.php`](database/migrations/2026_04_15_000170_create_media_table.php)): morph `mediable`, `path`, `title`, `alt_text`, `mime_type`.
- **Spatie migration** ([`2026_04_23_000002_update_media_table_for_spatie_media_library.php`](database/migrations/2026_04_23_000002_update_media_table_for_spatie_media_library.php)): adds Spatie columns and backfills `model_*` from `mediable_*`, `file_name` from `path`.
- **Bridge still active:** [`app/Support/MediaLibrary/LegacyMediaColumns.php`](app/Support/MediaLibrary/LegacyMediaColumns.php) registered in `AppServiceProvider` keeps writing `mediable_*` and `path` when those columns exist.
- **Tests** insert Spatie-shaped rows (and duplicate `mediable_*` for compatibility) via `DB::table('media')` in [`tests/Feature/ScheduledPublishingTest.php`](tests/Feature/ScheduledPublishingTest.php) and [`tests/Feature/TestimonialsModuleTest.php`](tests/Feature/TestimonialsModuleTest.php)—they do **not** use `App\Models\Media`.

**Important:** The `media` table is **live production data** for Spatie. Do **not** run `migrate:fresh`, drop `media`, or drop Spatie columns as part of removing `App\Models\Media`.

---

## Safe removal plan (model + docs only)

### 1. Pre-flight checks (read-only)

- Re-run repo search: `App\\Models\\Media`, `use App\Models\Media`, and filename `Models/Media.php` in non-plan docs.
- Optional on a dev DB: confirm rows use `model_type` / `file_name` (Spatie shape); legacy columns may still be populated by `LegacyMediaColumns`—that is expected.

### 2. Code removal (minimal diff)

- Delete [`app/Models/Media.php`](app/Models/Media.php).
- Update [`config/media-library.php`](config/media-library.php) comment (lines 41–43): note that Spatie’s model is explicit to avoid naming confusion with removed legacy code—not because a second app model remains.
- Update [`README.md`](README.md) model tree (~line 221): remove `Media.php` line (README already documents Spatie under “Media Library”; optionally add one line that media records are Spatie’s `Media`, not an app model).

### 3. Explicit non-goals (preserve Spatie + files)

- Do **not** change `'media_model'` in config (stays Spatie `Media::class`).
- Do **not** remove or alter: `LegacyMediaColumns`, `MediaLibrary*`, Filament media library, migrations, disks, or `public/uploads` (or `MEDIA_ROOT`) files.
- Do **not** edit [`database/migrations/2026_04_15_000170_create_media_table.php`](database/migrations/2026_04_15_000170_create_media_table.php) (already ran); additive migrations only if you ever drop legacy columns later.

### 4. Verification after removal

- `php artisan test` with focus on media-related suites: `tests/Feature/MediaLibraryTest.php`, `tests/Unit/MediaImageMetadataTest.php`, testimonial/scheduled publishing tests that touch `media` table.
- Smoke: Filament Media Library list/upload (manual or existing feature tests).

---

## Optional follow-up (separate task, not bundled with model removal)

Dropping legacy columns (`mediable_type`, `mediable_id`, `path`, `title`, `alt_text`, extra `mime_type` usage) requires:

1. Staging/production audit: any external reporting or SQL that reads `path` / `mediable_*` instead of Spatie fields.
2. Remove or narrow [`LegacyMediaColumns`](app/Support/MediaLibrary/LegacyMediaColumns.php) once columns are gone.
3. **Additive** migration to `dropColumn` only after audit; simplify feature tests to insert Spatie columns only.

This is **out of scope** for removing the unused model and should only be done with explicit approval and backup—column drops are irreversible without restore.

---

## Related names (do not remove)

- [`App\Models\MediaLibrary`](app/Models/MediaLibrary.php) — singleton “library” host model for Spatie collections.
- [`App\Models\MediaLibraryReference`](app/Models/MediaLibraryReference.php) — usage index; `belongsTo` Spatie `Media`.
- [`app/Support/Media/*`](app/Support/Media) — helpers for **Spatie** `Media` (metadata, featured image dimensions), not the legacy model.