# Media Uploads Deployment Guide

This project stores Spatie Media Library files on a dedicated `media` disk that points at a real directory inside the web root. No `storage:link` symlink is required for media.

## Environment variables

```env
MEDIA_DISK=media
MEDIA_ROOT=public/uploads
MEDIA_URL=/uploads
```

| Environment | `MEDIA_ROOT` | `MEDIA_URL` | Where files are |
|---|---|---|---|
| Local (XAMPP) | `public/uploads` | `/uploads` | `{project}/public/uploads` |
| Staging | `/home/devtech/public_html/uploads` | `/uploads` | Apache document root, not `ibntech-core/public` |
| Production | `/home/ibntech/public_html/uploads` | `/uploads` | Apache document root, not `ibntech-core/public` |

`MEDIA_ROOT` may be:

- **Relative** to the Laravel base path (`public/uploads`)
- **Absolute** on the server (recommended on cPanel when the document root is not the Laravel `public/` folder)

Do not hardcode server paths in PHP — only in `.env` per environment.

---

## Local

1. Ensure `.env` contains the `MEDIA_*` variables above.
2. Create the uploads directory if needed (git keeps `public/uploads/.gitignore`).
3. Clear config cache after changing env vars:

```bash
php artisan config:clear
php artisan storage:unlink   # optional; media no longer needs the symlink
```

4. Upload a test image in Filament and confirm the file appears under `public/uploads/...` and is reachable at `http://localhost/uploads/...`.

5. If migrating existing media from `storage/app/public`:

```bash
php artisan media:migrate-to-uploads-disk --dry-run
php artisan media:migrate-to-uploads-disk
# optional: move into purpose-based folders
php artisan media:migrate-to-uploads-disk --reorganize
```

6. Keep a queue worker running for Blog conversions:

```bash
php artisan queue:work --queue=media,default --tries=1 --timeout=900
```

---

## Staging (cPanel)

Account `/home/devtech`. Domain `dev.ibntech.com`.

```text
/home/devtech/ibntech-core/          Laravel application (public_path() is ibntech-core/public)
/home/devtech/public_html/           Apache document root
/home/devtech/public_html/uploads/   MEDIA_ROOT
```

1. Deploy with `deploy.sh`. It does not copy or delete `public/uploads/` or `public_html/uploads/`.
2. Keep the document root on `/home/devtech/public_html`. Do not point it at `ibntech-core/public`.
3. Set staging `.env` at `/home/devtech/ibntech-core/.env`:

```env
MEDIA_DISK=media
MEDIA_ROOT=/home/devtech/public_html/uploads
MEDIA_URL=/uploads
```

4. Ensure `/home/devtech/public_html/uploads` exists and is writable by PHP (`0755` or `0775` as appropriate).
5. Run (once, via cPanel Terminal / cron / locally against staging DB if available):

```bash
php artisan media:migrate-to-uploads-disk
php artisan optimize:clear
php artisan cms:optimize
```

Run cache commands on the staging server only; do not upload
`bootstrap/cache/*.php` from local.

6. Confirm `https://dev.ibntech.com/uploads/...` serves files directly (not through Laravel).
7. **Do not** rely on `php artisan storage:link` for media.

Optional Apache rewrite for old `/storage/...` bookmarks:

```apache
RewriteEngine On
RewriteRule ^storage/(.*)$ /uploads/$1 [L,R=301]
```

---

## Production (cPanel)

Account `/home/ibntech`. Domain `ibntech.com`.

```text
/home/ibntech/ibntech-core/          Laravel application
/home/ibntech/public_html/           Apache document root
/home/ibntech/public_html/uploads/   MEDIA_ROOT
```

1. Deploy with `deploy.sh` and set production `.env` at `/home/ibntech/ibntech-core/.env`:

```env
MEDIA_DISK=media
MEDIA_ROOT=/home/ibntech/public_html/uploads
MEDIA_URL=/uploads
APP_URL=https://ibntech.com
```

2. Ensure `/home/ibntech/public_html/uploads` exists and is writable. `deploy.sh` excludes `public/uploads/` from the app sync and never points `rsync --delete` at `public_html/` or `uploads/`.
3. Migrate existing media once:

```bash
php artisan media:migrate-to-uploads-disk --dry-run
php artisan media:migrate-to-uploads-disk
php artisan optimize:clear
php artisan cms:optimize
```

Run cache commands **on the Linux server only** after deployment. Never
upload locally generated `bootstrap/cache/*.php` files (see
`docs/PRODUCTION_DEPLOYMENT.md`).

4. Verify:
   - Filament upload/preview/delete
   - Frontend featured images, logos, OG images
   - PDF downloads (case studies / ebooks)
   - Blog conversions after queue processing

5. Schedule or keep a worker for the `media` queue (cron `queue:work` / Supervisor if available).

---

## Switching to cloud storage later

1. Configure the `s3` disk (or add an `r2` / `spaces` disk) in `config/filesystems.php`.
2. Set:

```env
MEDIA_DISK=s3
# plus AWS_* / endpoint variables
```

3. Sync existing files to the bucket and update `media.disk` / `media.conversions_disk` if needed.
4. No model/Filament code changes are required when disks are resolved through `config('media-library.disk_name')`.

---

## Uploads directory security (Apache)

Media is served directly from the web root (`/uploads/...`). Filament validates extensions and file content in PHP, but Apache can still execute a `.php` file if one is placed under `uploads/` (compromise, manual drop, or backup restore). Add **defense in depth** with an `uploads/.htaccess` that denies script execution.

| Environment | Install path |
|---|---|
| Local | `{project}/public/uploads/.htaccess` (tracked in Git) |
| Staging | `/home/devtech/public_html/uploads/.htaccess` |
| Production | `/home/ibntech/public_html/uploads/.htaccess` |

**Deploy does not copy** files into `public_html/uploads/` or `public/uploads/` media files. Copy the canonical template manually on each server:

```bash
# After reviewing docs/examples/uploads.htaccess
cp docs/examples/uploads.htaccess /home/devtech/public_html/uploads/.htaccess   # staging
chmod 644 /home/devtech/public_html/uploads/.htaccess
```

Use the production account path on production. Do not sync staging’s `public_html/.htaccess` or `uploads/.htaccess` onto production.

### If `uploads/.htaccess` is ignored

Append a deny rule to that environment’s **server-only** `public_html/.htaccess` (see `docs/DEPLOYMENT-GitHub-GUIDE.md`). Example:

```apache
RewriteEngine On
RewriteRule ^uploads/.+\.(?i:php[0-9]?|phtml|phar|cgi|pl|py|jsp|asp|aspx|shtml)$ - [F,L]
```

Place it before rules that send missing files to `index.php`.

### Verification (staging first, then production)

1. Create a synthetic test file on the server (not via the CMS):

   ```bash
   echo '<?php echo "EXECUTED"; ?>' > /home/devtech/public_html/uploads/_security-test-php.php
   ```

2. Expect **403** (or non-executing response), not `EXECUTED`:

   ```bash
   curl -sS -o /dev/null -w "%{http_code}\n" "https://dev.ibntech.com/uploads/_security-test-php.php"
   curl -sS "https://dev.ibntech.com/uploads/_security-test-php.php" | head -c 20
   ```

3. Remove the test file: `rm /home/devtech/public_html/uploads/_security-test-php.php`

4. Confirm a real image still returns **200** and the correct `Content-Type`, and Filament upload/preview still works.

5. Optional: `curl -sS -I "https://dev.ibntech.com/uploads/.../file.webp" | grep -i x-content-type-options` should show `nosniff`.

---

## Checklist

- [ ] `MEDIA_DISK`, `MEDIA_ROOT`, `MEDIA_URL` set per environment
- [ ] Uploads directory exists and is writable
- [ ] Existing media migrated with `media:migrate-to-uploads-disk`
- [ ] Config cache rebuilt after env changes
- [ ] Media URLs load as `/uploads/...` without Laravel routing
- [ ] Queue worker handles conversion jobs
- [ ] Optional `/storage` → `/uploads` rewrite enabled during transition
- [ ] `uploads/.htaccess` installed on staging and production (manual); verification curl tests passed
