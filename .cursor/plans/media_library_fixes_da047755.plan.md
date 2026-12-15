---
name: Media library fixes
overview: Keep one canonical library file for every image, stop Choose from Library from inserting extra visible media rows, add a Replace image action on existing image previews, and make usage tracking list each content record once.
todos:
  - id: retain-on-remove
    content: Store a canonical library file on content upload, and archive untracked media before Spatie deletes the attachment.
    status: pending
  - id: reuse-on-pick
    content: Hide copied attachments in the library and picker, and reuse an existing attachment for the same library file.
    status: pending
  - id: replace-action
    content: "Add a Replace image hint action on image fields that already have a preview: upload new or choose existing."
    status: pending
  - id: usage-dedupe
    content: Keep a usage row while any attachment remains, and show each page or post once.
    status: pending
  - id: tests
    content: Extend MediaLibraryTest for retain, reuse, replace, and single usage lines, then run the media tests.
    status: pending
isProject: false
---

# Media Library audit and fixes

The public site can stay on Spatie attachments. Featured images, content-block images, and Blog conversions already read media on the content record (`Page::featuredImageUrl()`, `contentBlockMedia()`, Blog `hero` / `thumb`). Those attachment rows stay. What changes is that each attachment points at one library original, the library screen stops listing the attachments, and deleting an attachment never deletes that original.

```mermaid
flowchart LR
  upload[Upload or replace] --> canonical[MediaLibrary file]
  pick[Choose from library] --> canonical
  canonical --> attachment[One Spatie attachment on the page or post]
  remove[Remove or replace on the record] --> dropAttachment[Delete attachment only]
  dropAttachment --> canonical
```

## Root causes

**1. Removing an image deletes the only file.** The Media Library grid is every row in `media` ([MediaLibraryResource::getEloquentQuery()](app/Filament/Resources/MediaLibrary/MediaLibraryResource.php)). A direct upload is stored only on the page, post, or case study. Clearing the field calls `deleteAbandonedFiles()` in Filament’s Spatie upload component, which `$media->delete()`s that row and the file. `singleFile()` collections (featured image, logos) do the same immediately when a new file is added. [MediaLibraryCopier](app/Support/MediaLibrary/MediaLibraryCopier.php) keeps the original only when the new file was copied from a `MediaLibrary` row via `preservingOriginal()`. A normal upload has no original to keep.

**2. There is no Replace action.** Image fields only get the native upload control plus one hint action, Choose from library, added in [SpatieMediaLibraryFileUpload::setUp()](app/Forms/Components/SpatieMediaLibraryFileUpload.php). That covers Pages, posts, case studies, eBooks, press releases, white papers, industries, landing pages, newsletters, testimonials, SEO images, website logos, and content-builder image and gallery blocks, because they all use this component.

**3. Choose from Library always inserts a new media row.** [MediaLibraryPicker::attach()](app/Support/MediaLibrary/MediaLibraryPicker.php) always calls `MediaLibraryCopier::copy()`, which runs `addMedia()` and writes `copied_from_media_id`. The new row has `model_type` of Page, Blog, and so on, so it shows up again in the grid and in the picker. Picking that copy creates another row whose `copied_from` is not a library id, so usage is not recorded against the original either. Nothing checks whether this field already references that library file.

**4. Usage drops or repeats the same record.** [MediaLibraryReferenceSync::removeCopiedToFromMedia()](app/Support/MediaLibrary/MediaLibraryReferenceSync.php) deletes the one `copied_to` row for that page or post when any one attachment is deleted. A second block or gallery image on the same record that still uses the file loses its line. The same record is also stored as `referenced_in` when block JSON has `library_media_id` or a library URL. [MediaLibraryUsage::dedupeReferences()](app/Support/MediaLibrary/MediaLibraryUsage.php) keys on `reason|label`, so “Copied to” and “Referenced in” both render, and two records with the same title can collapse into one. The details panel ([panel.blade.php](resources/views/filament/media-library/panel.blade.php), [details.blade.php](resources/views/filament/media-library/details.blade.php)) already prints `detailHtml()`; the Blade stays as it is.

This is application logic on the `media` disk. Local, staging, and production already share it through `MEDIA_DISK` / `MEDIA_ROOT` ([docs/media-library-architecture.md](docs/media-library-architecture.md)). No path, disk, or deploy change. Attachment files under `pages/`, `blogs/`, and the other purpose folders stay where the site serves them. Deploy does not delete `uploads/`.

## Fixes

### Keep the library file when a record lets go of it

- In the app file-upload component, override `saveUploadedFileUsing`: store the file on the `MediaLibrary` singleton first ([MediaLibraryUploader](app/Support/MediaLibrary/MediaLibraryUploader.php)), then copy that canonical file onto the content collection with `copied_from_media_id` and the existing custom properties (`block_id` included). The page still has its own attachment for URLs and conversions.
- On the Spatie `Media` `deleting` event, before the file is removed: if the row is not already a library file and its `copied_from_media_id` does not point at a live library file, copy it onto the library collection with `preservingOriginal()`. Then let the delete finish. That covers clear, replace, `singleFile()` replacement, and content-block orphan cleanup in [HasBlockContent](app/Models/Concerns/HasBlockContent.php). Skip the hook when a canonical file already exists so copies are not archived again.

### Stop duplicate library entries

- Hide attachments from the grid and the picker when `copied_from_media_id` points at a live library file. Apply that in [MediaLibraryResource::getEloquentQuery()](app/Filament/Resources/MediaLibrary/MediaLibraryResource.php) and [MediaLibraryCatalog::query()](app/Support/MediaLibrary/MediaLibraryCatalog.php). Legacy content files that are the only copy stay visible.
- In the picker, resolve the selection to the canonical library id (follow `copied_from` when present). If this collection, and this `block_id` for content blocks, already has an attachment for that id, put that uuid in the field state and do not insert another row. Otherwise copy once. For a single-file field, the state becomes only the chosen uuid so the previous attachment is the one Spatie removes.
- Do not delete existing attachment files. The site still serves those paths. Hiding them removes the duplicate cards without a data migration.

### Replace image

- Add `ReplaceImageAction` and register it with a second `hintAction()` on the shared upload component. `hintActions()` appends, so Choose from library stays.
- Show it only when the field accepts images and already has a file (a preview). PDF fields are unchanged.
- The modal offers a new upload or the existing library picker. Upload uses the same canonical-then-attach path. Library uses the reuse path above. Preview markup and the media grid are unchanged.

### Usage, one line per record

- `removeCopiedToFromMedia()` deletes the `copied_to` row only when that record has no remaining attachment with the same library id. Two pages, or two blocks on one post, each keep a line.
- Dedupe by referencer class and id, not by label text. If both `copied_to` and `referenced_in` exist, keep one. `orderBy('kind')` already yields `copied_to` first, so the visible reason stays “Copied to” when a copy exists, and “Referenced in” when the file is only embedded. `detailHtml()` markup stays the same.
- Picker resolution to the canonical id is what makes the second page show up on the original library file. Today, picking a content-owned duplicate stores `copied_from` against that duplicate, and [libraryMediaIdFromCopy()](app/Support/MediaLibrary/MediaLibraryReferenceSync.php) ignores it.

## Verification

Update [tests/Feature/MediaLibraryTest.php](tests/Feature/MediaLibraryTest.php):

- Removing or replacing a featured image deletes the attachment and leaves a library file on disk.
- Choosing the same library file twice does not add a second attachment or a second visible library row. A second page using that file is listed once on the original.
- Two content blocks on one post using the same file: removing one block still lists the post.
- A post that is both copied and URL-referenced appears once.
- The Replace image action is present on an image preview and absent on an empty field.

Run the media library feature tests and the content-scanner unit test. After implementation, walk through one admin edit screen locally (featured image and one content-block image): upload, choose existing, replace, remove, and confirm the library still has the file and the public field is empty only after remove. Staging and production use this same code once deployed; the uploads directory is outside the deploy sync, so the check there is the same four actions on one existing page. No schema wipe and no `migrate:fresh`.
