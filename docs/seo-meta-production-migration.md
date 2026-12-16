# SeoMeta unique index — production migration

Use this checklist when deploying the `2026_12_16_000001_add_unique_metable_index_to_seo_meta_table` migration to a live environment.

## Before deploy

1. **Backup the production database** (host snapshot or `mysqldump`).
2. SSH into the server (or use your host’s deploy panel) and `cd` to the Laravel project root.
3. **Audit duplicates** (read-only):

   ```bash
   php artisan seo-meta:audit-duplicates
   ```

   - Exit code `0` → no duplicate `(metable_type, metable_id)` groups; safe to migrate after deploy.
   - Exit code `1` → duplicates listed; fix before or during migrate (step 5).

4. Optional JSON report:

   ```bash
   php artisan seo-meta:audit-duplicates --json
   ```

## Deploy application code

1. Deploy the release branch that includes the new command, resolver, and migration file.
2. Ensure `.env` on production points at the **production** database (`APP_ENV=production`, correct `DB_*`).

## Run migration

1. Put the site in maintenance mode if your process requires it (often optional for this change):

   ```bash
   php artisan down
   ```

2. Install dependencies / optimize if that is part of your normal deploy (`composer install --no-dev`, etc.).

3. **If the audit found duplicates**, merge them explicitly (same logic as the migration):

   ```bash
   php artisan seo-meta:audit-duplicates --fix --force
   php artisan seo-meta:audit-duplicates
   ```

   The second command must exit `0`.

4. Run migrations (additive only):

   ```bash
   php artisan migrate --force
   ```

   The migration will:
   - Resolve any remaining duplicate groups automatically.
   - Null invalid `article_author_id` values that do not exist in `users`.
   - Replace the morph index with a **unique** index on `(metable_type, metable_id)`.
   - Add a foreign key on `article_author_id` → `users.id` (`nullOnDelete`).

5. Clear caches if you normally do after deploy:

   ```bash
   php artisan config:cache
   php artisan route:cache
   php artisan view:cache
   ```

6. Bring the site back up:

   ```bash
   php artisan up
   ```

## After deploy — smoke test

1. Re-run the audit:

   ```bash
   php artisan seo-meta:audit-duplicates
   ```

2. Manually check a few URLs: home page, one blog post, one landing page — view source for title, meta description, canonical, OG tags.

3. In Filament, open one record’s SEO tab and save without changes (confirms relationship save still works).

## Rollback (only if necessary)

```bash
php artisan migrate:rollback --step=1
```

This drops the unique index and `article_author_id` foreign key. It does **not** restore merged duplicate rows — restore from backup if you need that data.

## CI / non-interactive fix

```bash
php artisan seo-meta:audit-duplicates --fix --force --no-interaction
```