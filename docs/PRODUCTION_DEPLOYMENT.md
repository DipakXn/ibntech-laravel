# IBN Technologies — Production & Staging Deployment Guide (cPanel)

Comprehensive, step-by-step production deployment documentation for the **IBN Technologies Laravel CMS Platform**. This guide details how to deploy, configure, secure, and maintain the application in a cPanel hosting environment for both **Main Domain** (`production`) and **Staging Subdomain** (`staging`).

Related guides:

- [`docs/DEPLOYMENT-GitHub-GUIDE.md`](DEPLOYMENT-GitHub-GUIDE.md) — Git deploy. `deploy.sh` is the release path
- [`docs/media-uploads-deployment.md`](media-uploads-deployment.md) — environment-specific `MEDIA_*` setup
- [`docs/media-library-architecture.md`](media-library-architecture.md) — disk layout, path map, and migration options

The live layout is two cPanel accounts. Staging and production do not share a home directory, and neither document root is `ibntech-core/public`.

| | Staging | Production |
|---|---|---|
| Account home | `/home/devtech/` | `/home/ibntech/` |
| Domain | `dev.ibntech.com` | `ibntech.com` and `www.ibntech.com` |
| Laravel core | `/home/devtech/ibntech-core/` | `/home/ibntech/ibntech-core/` |
| Document root | `/home/devtech/public_html/` | `/home/ibntech/public_html/` |
| Media (`MEDIA_ROOT`) | `/home/devtech/public_html/uploads` | `/home/ibntech/public_html/uploads` |
| Git clone | `/home/devtech/repositories/ibntech-laravel` (`staging`) | Branch `main`. Path **TO VERIFY ON SERVER**. Not `public_html` and not `ibntech-core` |

`public/bootstrap-path.php` maps those hosts to those core paths. Local `localhost` / `127.0.0.1` uses the directory above `public/`.

---

## Table of Contents

1. [System Requirements & Architecture Overview](#1-system-requirements--architecture-overview)
2. [cPanel Deployment Architecture Options](#2-cpanel-deployment-architecture-options)
3. [Environment Configuration (`.env`)](#3-environment-configuration-env)
4. [Pre-Deployment Local Preparation](#4-pre-deployment-local-preparation)
5. [Step-by-Step Deployment Instructions](#5-step-by-step-deployment-instructions)
   - [Step 1: Database Setup in cPanel](#step-1-database-setup-in-cpanel)
   - [Step 2: File Upload & Directory Placement](#step-2-file-upload--directory-placement)
   - [Step 3: Environment Setup & Encryption Key](#step-3-environment-setup--encryption-key)
   - [Step 4: Database Migrations & Initial Seeding](#step-4-database-migrations--initial-seeding)
   - [Step 5: Media Storage Setup & Migration](#step-5-media-storage-setup--migration)
   - [Step 6: File & Directory Permissions](#step-6-file--directory-permissions)
   - [Step 7: Framework Cache & Asset Optimization](#step-7-framework-cache--asset-optimization)
6. [Staging Environment Setup](#6-staging-environment-setup)
7. [Automating Background Tasks & Queues in cPanel](#7-automating-background-tasks--queues-in-cpanel)
   - [Laravel Scheduler (Cron Job)](#laravel-scheduler-cron-job)
   - [Queue Worker Management](#queue-worker-management)
8. [Post-Deployment Verification Protocol](#8-post-deployment-verification-protocol)
9. [Troubleshooting & Common Deployment Issues](#9-troubleshooting--common-deployment-issues)
10. [Production Deployment Checklist](#10-production-deployment-checklist)
11. [Future Updates, Maintenance & Backups](#11-future-updates-maintenance--backups)
12. [Historical Old Submissions CSV import](#12-historical-old-submissions-csv-import)

---

## 1. System Requirements & Architecture Overview

Before deploying, ensure the target cPanel server meets the following software requirements:

### Server Requirements

| Component | Minimum Version | Recommended Version | Notes |
|---|---|---|---|
| **PHP** | `8.2.0` | `8.3.x` | Required for Laravel 12, Filament v5, Livewire v4 |
| **MySQL / MariaDB** | `8.0+` / `10.6+` | MySQL `8.0+` | InnoDB engine with `utf8mb4` support |
| **Web Server** | Apache `2.4+` / Nginx | Apache with `mod_rewrite` | Enabled `mod_deflate`, `mod_expires`, `mod_headers` |
| **SSL Certificate** | TLS 1.2+ | AutoSSL / Let's Encrypt | HTTPS mandatory for forms, sessions, and canonical URLs |
| **Node.js** *(Local Build)* | `18.x` | `20.x+` | Assets are pre-compiled locally via Vite |
| **Composer** | `2.6+` | `2.7+` | Production dependencies installed via `--no-dev` |

### Required PHP Extensions

Ensure the following PHP extensions are enabled in cPanel (**PHP Select** or **MultiPHP Manager**):

- `bcmath`, `ctype`, `curl`, `dom`, `fileinfo`, `gd` or `imagick` (required for Spatie Media Library image conversions), `intl` (required for E.164 phone validation / `intl-tel-input` workflows), `json`, `libxml`, `mbstring`, `openssl`, `pdo`, `pdo_mysql`, `tokenizer`, `xml`, `zip`.

In **MultiPHP INI Editor** for the site’s PHP version, set `upload_max_filesize = 12M` and `post_max_size = 16M`. `post_max_size` must stay larger than `upload_max_filesize`. Livewire’s temporary upload allows 12 MB, and the Case Study / eBook PDF field allows 10 MB. The usual cPanel default of 2 MB accepts small images and rejects a multi-megabyte PDF with HTTP 422.

### Core Application Characteristics

- **Framework**: Laravel 12.x
- **Admin Panel**: Filament v5 served at `/admin` (IBNTECH Control branding)
- **Frontend Stack**: Vite, Tailwind CSS v4, Alpine.js (via Livewire), `intl-tel-input`
- **Livewire**: v4 form components for contact, lead, newsletter, and gated downloads
- **Media Management**: Spatie Media Library using dedicated `media` disk (`MEDIA_ROOT` / `MEDIA_URL`), eliminating `storage:link` symlink dependency for uploads
- **Path Bootstrapping**: Dynamic base path resolver (`public/bootstrap-path.php`) for Local, Staging, and Production document-root separation
- **SEO & Canonical URLs**: Trailing slash enforcement (`EnsureTrailingSlash` middleware) on public routes
- **Asynchronous Mail**: Database queue (`QUEUE_CONNECTION=database`) for lead notification emails
- **Database Caching & Sessions**: `CACHE_STORE=database` and `SESSION_DRIVER=database` by default
- **Observability**: Laravel Telescope (disable or tightly gate in production), Filament Queue Monitor & Log Viewer

---

## 2. cPanel directory layout

cPanel assigns `public_html` as the web root. The Laravel core stays outside that directory. Do not point a domain's document root at `ibntech-core` or `ibntech-core/public`. Those directories hold `.env`, `storage/`, `vendor/`, and application code.

Staging and production are separate accounts. There is no `ibntech-staging` directory and no `public_html/dev` document root.

### Staging — `/home/devtech/`

```text
/home/devtech/
├── ibntech-core/                     Laravel application (not web-accessible)
│   ├── app/
│   ├── bootstrap/
│   ├── public/                       Laravel public_path(); not the Apache root
│   ├── storage/
│   ├── vendor/                       created by composer install on the server
│   └── .env
├── public_html/                      Document root for dev.ibntech.com
│   ├── build/
│   ├── css/  js/  fonts/  images/  favicon_io/  vendor/
│   ├── uploads/                      MEDIA_ROOT
│   ├── .htaccess                     server-only; deploy does not replace it
│   ├── bootstrap-path.php
│   ├── index.php
│   └── robots.txt                    Apache copy; CMS writes the core public/robots.txt
└── repositories/ibntech-laravel/     Git clone, branch staging
```

### Production — `/home/ibntech/`

```text
/home/ibntech/
├── ibntech-core/                     Laravel application (not web-accessible)
│   └── .env
├── public_html/                      Document root for ibntech.com
│   ├── build/
│   ├── uploads/                      MEDIA_ROOT
│   ├── .htaccess
│   ├── bootstrap-path.php
│   └── index.php
└── repositories/                     Git clone, branch main (path TO VERIFY ON SERVER)
```

`deploy.sh` publishes Git web files to both `ibntech-core/public/` and `public_html/`. It does not copy `.env`, `.htaccess`, `storage/`, `public/uploads/`, `public/hot`, or `robots.txt`. Media stays in `public_html/uploads/` because `MEDIA_ROOT` is an absolute path there. Locally, `MEDIA_ROOT=public/uploads` is relative to the project root.

---

## 3. Environment Configuration (`.env`)

Create a production `.env` file based on `.env.example`. Replace placeholders with actual production credentials.

### Production `.env` Template

```env
APP_NAME="IBN Technologies"
APP_ENV=production
APP_KEY=base64:YOUR_GENERATED_APP_KEY_HERE
APP_DEBUG=false
APP_URL=https://ibntech.com

APP_LOCALE=en
APP_FALLBACK_LOCALE=en
APP_FAKER_LOCALE=en_US

APP_MAINTENANCE_DRIVER=file

LOG_CHANNEL=daily
LOG_STACK=daily
LOG_LEVEL=error
LOG_DAILY_DAYS=14

DEBUGBAR_ENABLED=false
TELESCOPE_ENABLED=false

# Database Configuration (cPanel MySQL)
DB_CONNECTION=mysql
DB_HOST=127.0.0.1
DB_PORT=3306
DB_DATABASE=cpaneluser_ibntech
DB_USERNAME=cpaneluser_ibnuser
DB_PASSWORD=SecureProductionPassword123!

# Session & Cache (Database-backed for stability on shared hosting)
SESSION_DRIVER=database
SESSION_LIFETIME=120
SESSION_ENCRYPT=true
SESSION_SECURE_COOKIE=true
SESSION_PATH=/
SESSION_DOMAIN=ibntech.com

FILESYSTEM_DISK=local
QUEUE_CONNECTION=database
QUEUE_FAILED_DRIVER=database-uuids
QUEUE_MONITOR_MAX=100
CACHE_STORE=database

# Dedicated Spatie Media Library Disk (no storage:link required)
MEDIA_DISK=media
MEDIA_ROOT=/home/ibntech/public_html/uploads
MEDIA_URL=/uploads
# MEDIA_PREFIX=
# MEDIA_FALLBACK_PATH=media/miscellaneous/{YYYY}/{MM}
# MEDIA_QUEUE=media
# MEDIA_QUEUE_CONNECTION=database

# SMTP Email Configuration
MAIL_MAILER=smtp
MAIL_HOST=mail.ibntech.com
MAIL_PORT=465
MAIL_USERNAME=notifications@ibntech.com
MAIL_PASSWORD=YourMailPasswordHere
MAIL_ENCRYPTION=ssl
MAIL_FROM_ADDRESS="notifications@ibntech.com"
MAIL_FROM_NAME="IBN Technologies"

# Lead notification destination (Contact, Lead, Newsletter, gated downloads)
MAIL_LEAD_NOTIFICATION_TO="sales@ibntech.com"

# Google reCAPTCHA v2 (Production Keys)
RECAPTCHA_SITE_KEY=6Lxxxxxx_YOUR_PRODUCTION_SITE_KEY
RECAPTCHA_SECRET_KEY=6Lxxxxxx_YOUR_PRODUCTION_SECRET_KEY

# Vite App Name
VITE_APP_NAME="${APP_NAME}"
```

### Session security (local vs HTTPS servers)

Filament admin authentication uses Laravel’s session cookie. With the default `SESSION_DRIVER=database`, session payloads live in the `sessions` table. On HTTPS staging and production, encrypt that data at rest and mark the session cookie `Secure` so the session ID is not sent over cleartext HTTP.

**Recommended values**

| Environment | `APP_URL` | `SESSION_ENCRYPT` | `SESSION_SECURE_COOKIE` | `SESSION_DOMAIN` |
|---|---|---|---|---|
| Local | `http://…` | `false` (`.env.example` default) | unset or `false` | unset / `null` |
| Staging | `https://dev.ibntech.com` | `true` | `true` | e.g. `dev.ibntech.com` |
| Production | `https://ibntech.com` | `true` | `true` | e.g. `ibntech.com` |

[`config/session.php`](../config/session.php) maps these variables. `SESSION_HTTP_ONLY` defaults to `true` and `SESSION_SAME_SITE` defaults to `lax`; you normally do not need to change them for the admin panel.

**Local HTTP development** — Keep `SESSION_ENCRYPT=false` and leave `SESSION_SECURE_COOKIE` unset (or `false`) when `APP_URL` uses `http://`, as in `.env.example`. Browsers do not send `Secure` cookies on plain HTTP. If you set `SESSION_SECURE_COOKIE=true` locally while browsing over HTTP (`php artisan serve`, XAMPP, and similar), the session never sticks and `/admin` login loops.

**Staging and production (HTTPS)** — Set `SESSION_ENCRYPT=true` so Laravel encrypts serialized session data before writing to storage (requires a stable `APP_KEY`). Set `SESSION_SECURE_COOKIE=true` so the session cookie includes the `Secure` attribute. This flag is explicit: it does not follow `APP_URL` automatically.

**Cloudflare** — When Cloudflare proxy trust is enabled, [`AppServiceProvider`](../app/Providers/AppServiceProvider.php) honors forwarded protocol headers for URL generation. That does not replace `SESSION_SECURE_COOKIE=true` on HTTPS deployments.

**After changing session variables** on a server:

```bash
php artisan optimize:clear
php artisan cms:optimize
```

**Verification** — Sign in at `/admin`. In browser devtools → Application → Cookies, confirm the `{app}-session` cookie shows **Secure** and **HttpOnly** on staging and production, and that you remain signed in after navigation.

> [!NOTE]
> Edit session variables only in each server’s `.env`. Do not copy production `.env` into Git, and do not overwrite live environment files from this repository.

### Media PATH `.env` Setup by Environment

To eliminate `storage:link` dependencies and store uploads directly in the webserver directory across environments, set `MEDIA_ROOT` in each environment's `.env`:

#### 1. Local Development
```env
MEDIA_DISK=media
MEDIA_ROOT=public/uploads
MEDIA_URL=/uploads
```

*(Windows absolute path example, if preferred: `MEDIA_ROOT=C:\path\to\ibntech-laravel\public\uploads`)*

#### 2. Staging Environment
```env
MEDIA_DISK=media
MEDIA_ROOT=/home/devtech/public_html/uploads
MEDIA_URL=/uploads
```

#### 3. Production Environment
```env
MEDIA_DISK=media
MEDIA_ROOT=/home/ibntech/public_html/uploads
MEDIA_URL=/uploads
```

`MEDIA_ROOT` may be:

- **Relative** to the Laravel base path (`public/uploads`) — convenient locally
- **Absolute** on the server — **recommended on cPanel** when the document root is not the Laravel `public/` folder

> [!IMPORTANT]
> `MAIL_LEAD_NOTIFICATION_TO` is required for async lead emails (`SendLeadSubmissionNotification`). Contact, Lead, Newsletter Inquiry, eBook download, and Case Study download notifications will not reach your team if this variable is missing or incorrect.

> [!WARNING]
> Never set `APP_DEBUG=true` in production. Debug mode can expose database passwords, API keys, and stack traces to visitors during errors. Also keep `DEBUGBAR_ENABLED=false` and `TELESCOPE_ENABLED=false` (or tightly gate Telescope) on production.

### Optional: Redis (VPS / Dedicated)

When Redis is available, prefer it for cache, queue, and sessions:

```env
CACHE_STORE=redis
QUEUE_CONNECTION=redis
SESSION_DRIVER=redis
REDIS_CLIENT=phpredis
REDIS_HOST=127.0.0.1
REDIS_PASSWORD=null
REDIS_PORT=6379
```

### Optional: Cloud Media (S3 / R2 / Spaces)

For multi-server or CDN setups:

```env
MEDIA_DISK=s3
AWS_ACCESS_KEY_ID=...
AWS_SECRET_ACCESS_KEY=...
AWS_DEFAULT_REGION=us-east-1
AWS_BUCKET=...
AWS_USE_PATH_STYLE_ENDPOINT=false
```

No application code changes are required when media collections resolve the disk through `config('media-library.disk_name')`.

---

## 4. Pre-Deployment Local Preparation

Compile frontend assets and prepare vendor dependencies on your local development machine or CI/CD runner before uploading.

### 1. Execute Fresh Asset Build

```bash
# Clean previous build artifacts
rm -rf public/build

# Install Node dependencies
npm ci

# Build optimized production assets
npm run build
```

*Verify that `public/build/manifest.json` and compiled assets in `public/build/assets/` exist. Filament admin theme assets are compiled via Vite (`resources/css/filament/admin/theme.css`).*

### 2. Install Production PHP Dependencies

```bash
# Install PHP packages without development tools
composer install --no-dev --optimize-autoloader
```

### 3. Create Deployment Archive

Compress the project into a `.zip` archive for upload.

**Exclude the following from the zip:**

- `node_modules/`
- `.git/`
- `.github/`
- `tests/`
- `.env` *(create on the target server)*
- `storage/logs/*.log`
- `storage/framework/cache/data/*` (optional; regenerated on server)
- Local debug artifacts (`storage/debugbar/`, etc.)
- **`bootstrap/cache/*.php`** *(critical — never deploy locally generated Laravel caches)*

**Never run locally before creating the zip:**

- `php artisan config:cache`
- `php artisan route:cache`
- `php artisan view:cache`
- `php artisan event:cache`
- `php artisan cms:optimize`
- `php artisan optimize`

These commands bake absolute filesystem paths from your local machine (for example `C:\Users\...` on Windows) into `bootstrap/cache/config.php` and related files. If those files reach cPanel/Linux, Laravel will try to use the Windows paths and can create malformed folders in `public_html/` or the core directory.

> [!CAUTION]
> **Laravel cache must be generated on the Linux server after deployment, never locally and uploaded.** After every deploy, run `php artisan optimize:clear` then `php artisan cms:optimize` from `/home/devtech/ibntech-core` (or your server core path) so paths resolve to `/home/devtech/ibntech-core/storage/...`.

**Always include:**

- Do not upload `vendor/` or `node_modules/`. `deploy.sh` runs `composer install` on the server. Neither directory is tracked in Git.
- `public/build/` *(required — Vite production assets)*
- `public/uploads/.gitignore` *(directory scaffolding; do not wipe existing production uploads on update)*

---

## 5. Step-by-Step Deployment Instructions

### Step 1: Database Setup in cPanel

1. Log into your cPanel account.
2. Navigate to **MySQL® Databases** (or **MySQL® Database Wizard**).
3. Create a new database (e.g., `cpaneluser_ibntech`).
4. Create a new database user (e.g., `cpaneluser_ibnuser`) with a strong, random password.
5. Add the user to the database and grant **ALL PRIVILEGES**.
6. Ensure the database collation is set to `utf8mb4_unicode_ci` or `utf8mb4_0900_ai_ci`.

---

### Step 2: File Upload & Directory Placement

#### 1. Upload & Extract Core Code

- Open cPanel **File Manager**.
- Code releases use Git and `deploy.sh`. See `docs/DEPLOYMENT-GitHub-GUIDE.md`. The archive steps below are only for a first manual placement.
- Staging home is `/home/devtech/`. Production home is `/home/ibntech/`.
- Upload the deployment archive.
- Extract the archive to `/home/ibntech/ibntech-core/`.

#### 2. Move Public Assets to `public_html`

- Go inside `/home/ibntech/ibntech-core/public/`.
- Copy `index.php`, `bootstrap-path.php`, `build/`, `css/`, `js/`, `fonts/`, `images/`, `favicon_io/`, and `vendor/` (Font Awesome) into `/home/ibntech/public_html/`.
- Do not replace an existing `public_html/.htaccess`, `public_html/uploads/`, or `public_html/robots.txt`. On staging, use `/home/devtech/ibntech-core/public/` and `/home/devtech/public_html/` the same way.

> [!CAUTION]
> On subsequent deploys, **do not overwrite** or delete `public_html/uploads/` — that directory contains live media. Sync only code and `build/` assets unless you intentionally restore media from backup.

#### 3. Base Path Resolver (`bootstrap-path.php`) & `index.php`

`public/bootstrap-path.php` resolves the Laravel core directory from the request host so `index.php` stays environment-agnostic.

**Configure host → path mappings for this project before go-live.** Example for IBN Technologies:

```php
<?php

/*
|--------------------------------------------------------------------------
| Laravel Base Path Resolver
|--------------------------------------------------------------------------
|
| This file determines the Laravel application root based on the current
| environment. No changes are required to index.php.
|
*/

$host = $_SERVER['HTTP_HOST'] ?? '';

return match (true) {

    // Local Development
    str_contains($host, 'localhost'),
    str_contains($host, '127.0.0.1') =>
        dirname(__DIR__),

    // Staging
    $host === 'dev.ibntech.com' =>
        '/home/devtech/ibntech-core',

    // Production
    $host === 'ibntech.com' ||
    $host === 'www.ibntech.com' =>
        '/home/ibntech/ibntech-core',

    // Fallback
    default =>
        dirname(__DIR__),
};
```

**`public/index.php`** (shipped with the project — no per-environment edits required):

```php
<?php

use Illuminate\Foundation\Application;
use Illuminate\Http\Request;

define('LARAVEL_START', microtime(true));

$laravelPath = require __DIR__ . '/bootstrap-path.php';

if (file_exists($maintenance = $laravelPath . '/storage/framework/maintenance.php')) {
    require $maintenance;
}

require $laravelPath . '/vendor/autoload.php';

$app = require_once $laravelPath . '/bootstrap/app.php';

$app->handleRequest(Request::capture());
```

> [!IMPORTANT]
> Confirm that the hostnames and absolute paths in `bootstrap-path.php` match your real cPanel account and DNS. Incorrect mappings produce missing `vendor/autoload.php` / blank 500 responses.

#### 4. Trailing Slash Compatibility (`.htaccess`)

The application enforces trailing slashes via `EnsureTrailingSlash` middleware (301). Laravel’s default `public/.htaccess` *removes* trailing slashes for non-directories, which can conflict on some hosts.

For the `public_html` document root, prefer rewrite rules that do not strip trailing slashes from application routes, and that exclude static asset paths. Example Apache rules (adapt as needed; keep Authorization / XSRF header handling from the live server `.htaccess`, which deploy does not replace):

```apache
<IfModule mod_rewrite.c>
    <IfModule mod_negotiation.c>
        Options -MultiViews -Indexes
    </IfModule>

    RewriteEngine On

    # Handle Authorization Header
    RewriteCond %{HTTP:Authorization} .
    RewriteRule .* - [E=HTTP_AUTHORIZATION:%{HTTP:Authorization}]

    # Handle X-XSRF-Token Header
    RewriteCond %{HTTP:x-xsrf-token} .
    RewriteRule .* - [E=HTTP_X_XSRF_TOKEN:%{HTTP:X-XSRF-Token}]

    # Optional: legacy /storage media URLs → /uploads (transition period)
    RewriteRule ^storage/(.*)$ /uploads/$1 [L,R=301]

    # Enforce trailing slash for app routes (exclude real files/dirs & known assets)
    RewriteCond %{REQUEST_FILENAME} !-d
    RewriteCond %{REQUEST_FILENAME} !-f
    RewriteCond %{REQUEST_METHOD} GET
    RewriteCond %{REQUEST_URI} !(.*)/$
    RewriteCond %{REQUEST_URI} !(.*)uploads
    RewriteCond %{REQUEST_URI} !(.*)build
    RewriteCond %{REQUEST_URI} !(.*)assets
    RewriteCond %{REQUEST_URI} !(.*)favicon_io
    RewriteCond %{REQUEST_URI} !(.*)admin
    RewriteCond %{REQUEST_URI} !(.*)livewire
    RewriteCond %{REQUEST_URI} !(.*)telescope
    RewriteCond %{REQUEST_URI} !^/robots\.txt$
    RewriteCond %{REQUEST_URI} !^/favicon\.ico$
    RewriteCond %{REQUEST_URI} !^/up$
    RewriteCond %{REQUEST_URI} !\.(.[a-zA-Z0-9]+)$
    RewriteRule ^(.*)$ %{REQUEST_URI}/ [L,R=301]

    # Front controller
    RewriteCond %{REQUEST_FILENAME} !-d
    RewriteCond %{REQUEST_FILENAME} !-f
    RewriteRule ^ index.php [L]
</IfModule>
```

---

### Step 3: Environment Setup & Encryption Key

1. Inside `/home/ibntech/ibntech-core/`, create a `.env` file.
2. Paste the production configuration from [Section 3](#3-environment-configuration-env).
3. Open cPanel **Terminal** (or connect via SSH) and generate a secure `APP_KEY`:

```bash
cd /home/ibntech/ibntech-core
php artisan key:generate
```

---

### Step 4: Database Migrations & Initial Seeding

Run database migrations and seed the default users, website settings, and demo CMS content (first install only — or seed selectively on empty databases):

```bash
cd /home/ibntech/ibntech-core

# Run migrations in production mode
php artisan migrate --force

# Seed initial admin/author users, website settings, and demo CMS content
php artisan db:seed --force
```

> [!NOTE]
> Default accounts created by `DatabaseSeeder`:
>
> | Role | Email | Password |
> |---|---|---|
> | Administrator | `admin@example.com` | `password` |
> | Author | `author@example.com` | `password` |
>
> **Change these passwords immediately** after first login at `/ibn-tech-cms-login`. Prefer creating production users with real emails before go-live and deactivating or deleting demo accounts.
>
> Seeding does not overwrite an existing user's password or role. On a new production database, set `SEED_ADMIN_PASSWORD` before `db:seed`. Leave `CMS_LEGACY_SUPER_ADMIN_EMAILS` empty so administrator access comes only from the role column. The local default password `password` is not used outside the local environment.
>
> Before go-live (and after any change to administrator env vars), run `php artisan cms:audit-administrators --strict`. If legacy-only administrators appear, run `php artisan cms:promote-legacy-administrators --execute`, then clear `CMS_LEGACY_SUPER_ADMIN_EMAILS`, run `php artisan config:cache`, and audit again.

> [!TIP]
> On an existing production database that already has content, run **only** `php artisan migrate --force`. Do **not** re-seed `CmsDemoSeeder` unless you intentionally want demo content.

---

### Step 5: Media Storage Setup & Migration

Spatie Media Library stores uploaded media (featured images, OG images, logos, PDFs for case studies/ebooks, content-block images) under `MEDIA_ROOT` (e.g. `/home/ibntech/public_html/uploads`).

**No symbolic links (`php artisan storage:link`) are required for media serving.** Apache/Nginx serves files directly from the uploads directory.

#### Ensure uploads directory exists

```bash
mkdir -p /home/ibntech/public_html/uploads
chmod 755 /home/ibntech/public_html/uploads
```

#### Migrating existing legacy media

If migrating from an installation that used `storage/app/public` (legacy `public` disk):

```bash
cd /home/ibntech/ibntech-core

# Preview changes
php artisan media:migrate-to-uploads-disk --dry-run

# Copy files and update media.disk columns
php artisan media:migrate-to-uploads-disk

# Optional: move into purpose-based folders (blogs/featured, logos, seo, etc.)
php artisan media:migrate-to-uploads-disk --reorganize
```

This command:

1. Copies media files from the source disk (default `public`) to the target media disk.
2. Updates `disk` / related columns on Spatie `media` records.
3. Optionally reorganizes into the purpose-based layout described in `docs/media-library-architecture.md`.

After migration, rebuild config cache on the server so `MEDIA_*` values are active:

```bash
php artisan optimize:clear
php artisan cms:optimize
```

---

### Step 6: File & Directory Permissions

Incorrect file permissions will trigger `500 Internal Server Error` or prevent uploads. Set permissions as follows:

```bash
# Directories set to 755
find /home/ibntech/ibntech-core -type d -exec chmod 755 {} \;
find /home/ibntech/public_html -type d -exec chmod 755 {} \;

# Files set to 644
find /home/ibntech/ibntech-core -type f -exec chmod 644 {} \;
find /home/ibntech/public_html -type f -exec chmod 644 {} \;

# Storage and Bootstrap Cache must be writable by the web server
chmod -R 775 /home/ibntech/ibntech-core/storage
chmod -R 775 /home/ibntech/ibntech-core/bootstrap/cache

# Uploads must be writable for Filament / Spatie uploads
chmod -R 775 /home/ibntech/public_html/uploads
```

Some shared hosts require `777` on `storage` / `bootstrap/cache` / `uploads` if the PHP user differs from the account owner — use the least privilege that works.

---

### Step 7: Framework Cache & Asset Optimization

Compile configurations, routes, and Blade views into production caches **on the server only**:

```bash
cd /home/devtech/ibntech-core

# Clear any stale or locally uploaded cache (required after every zip deploy)
php artisan optimize:clear

# Rebuild production caches (project helper) — must run on Linux, not locally
php artisan cms:optimize
# Equivalent to: config:cache + route:cache + view:cache

# Optional additional caches
php artisan event:cache

# Upgrade / optimize Filament admin assets
php artisan filament:upgrade
php artisan filament:optimize
```

Confirm Vite assets are present at `public_html/build/manifest.json`.

---

## 6. Staging environment

Staging is the cPanel account `/home/devtech`, domain `dev.ibntech.com`, document root `/home/devtech/public_html`. It is not a folder named `public_html/dev` on the production account, and the core is not `ibntech-staging`.

The directory tree is in [section 2](#2-cpanel-directory-layout).

### Staging configuration checklist

1. **Document root**: keep `dev.ibntech.com` on `/home/devtech/public_html`.
2. **Dedicated staging database**: never share the production database. The database named in the first staging error log was `devtech_ibntech_laravel_12`.
3. **Staging `.env`**: file `/home/devtech/ibntech-core/.env`.

```env
APP_ENV=staging
APP_DEBUG=false
APP_URL=https://dev.ibntech.com
DB_DATABASE=cpaneluser_ibn_stg

SESSION_ENCRYPT=true
SESSION_SECURE_COOKIE=true
SESSION_DOMAIN=dev.ibntech.com

MEDIA_DISK=media
MEDIA_ROOT=/home/devtech/public_html/uploads
MEDIA_URL=/uploads

TELESCOPE_ENABLED=false
DEBUGBAR_ENABLED=false

# Prefer staging SMTP or a safe sink; never point staging leads at production inboxes by accident
MAIL_LEAD_NOTIFICATION_TO="staging-leads@ibntech.com"

# Use Google reCAPTCHA keys registered for the staging hostname
RECAPTCHA_SITE_KEY=...
RECAPTCHA_SECRET_KEY=...
```

4. **Session security**: Staging is served over HTTPS. Use the same `SESSION_ENCRYPT=true` and `SESSION_SECURE_COOKIE=true` as production, with `SESSION_DOMAIN=dev.ibntech.com` and `APP_URL=https://dev.ibntech.com`. See [Session security (local vs HTTPS servers)](#session-security-local-vs-https-servers).
5. **Prevent Search Engine Indexing**: In Website Settings / SEO defaults for staging, set robots to `noindex, nofollow` (and ensure staging `robots.txt` disallows crawling) to avoid duplicate-content penalties.
6. **Path bootstrapping**: `public/bootstrap-path.php` already maps `dev.ibntech.com` to `/home/devtech/ibntech-core` and `ibntech.com` / `www.ibntech.com` to `/home/ibntech/ibntech-core`. Do not point it at `ibntech-staging`.
7. **Admin uploads**: the Cloudflare zone for `ibntech.com` also covers `dev.ibntech.com`. Filament uploads need the WAF skip in [Issue 10](#issue-10-admin-file-upload-returns-403-cloudflare-owasp), PHP limits of `upload_max_filesize = 12M` and `post_max_size = 16M` ([Issue 12](#issue-12-pdf-or-large-file-upload-returns-422)), and the absolute `MEDIA_ROOT` above so previews are not 404 ([Issue 11](#issue-11-upload-succeeds-but-the-preview-url-returns-404)).

---

## 7. Automating Background Tasks & Queues in cPanel

IBN Technologies relies on background processes for:

1. **Scheduled Tasks**: Queue backlog monitoring (`queue:monitor`) when `QUEUE_CONNECTION=database` (see `bootstrap/app.php`).
2. **Database Queue**: Asynchronous lead notification emails and Spatie media conversions (Blog hero/thumb WebP + responsive images).

### Laravel Scheduler (Cron Job)

Set up a system Cron Job in cPanel to invoke Laravel's schedule runner every minute.

1. Log into cPanel and click **Cron Jobs**.
2. Under **Common Settings**, select **Once Per Minute (`* * * * *`)**.
3. Set the command to:

Staging (`/home/devtech`, PHP 8.4 EasyApache):

```bash
/usr/local/bin/ea-php84 /home/devtech/ibntech-core/artisan schedule:run >> /dev/null 2>&1
```

Production (`/home/ibntech`). Use that account's `PHP_BIN` from `deploy-config.sh` if it is not `ea-php84`:

```bash
/usr/local/bin/ea-php84 /home/ibntech/ibntech-core/artisan schedule:run >> /dev/null 2>&1
```

Optional Telescope prune (only if Telescope remains enabled):

```bash
# Daily at 02:00 — example cron
0 2 * * * /usr/local/bin/php /home/ibntech/ibntech-core/artisan telescope:prune --hours=48 >> /dev/null 2>&1
```

---

### Queue Worker Management

Media conversions should use a long timeout; lead emails are short jobs. Prefer processing **`media` then `default`**:

```bash
php artisan queue:work --queue=media,default --tries=1 --timeout=900
```

Because standard cPanel shared hosting does not include Supervisor, use one of the strategies below.

#### Strategy 1: cPanel Cron Job Worker (Recommended for Shared Hosting)

Run a cron job every 1–5 minutes to process queued jobs and exit cleanly:

```bash
/usr/local/bin/php /home/ibntech/ibntech-core/artisan queue:work database --queue=media,default --stop-when-empty --tries=3 --timeout=900 >> /dev/null 2>&1
```

- `--stop-when-empty`: Processes pending jobs then exits (low memory footprint).
- `--tries=3`: Retries failed jobs before moving them to `failed_jobs`.
- `--timeout=900`: Allows long-running image conversions; shorten if your host kills long PHP processes.

#### Strategy 2: Persistent Daemon / Supervisor (VPS / Dedicated)

If your host supports Supervisor (`/etc/supervisor/conf.d/ibntech-worker.conf`):

```ini
[program:ibntech-worker]
process_name=%(program_name)s_%(process_num)02d
command=php /home/ibntech/ibntech-core/artisan queue:work database --queue=media,default --sleep=3 --tries=3 --timeout=900 --max-time=3600
autostart=true
autorestart=true
user=USER
numprocs=1
redirect_stderr=true
stdout_logfile=/home/ibntech/ibntech-core/storage/logs/worker.log
stopwaitsecs=3600
```

After deploy or code change that affects jobs:

```bash
php artisan queue:restart
```

---

## 8. Post-Deployment Verification Protocol

Complete this verification protocol immediately following every production release.

### Public Website Checklist

- [ ] **HTTPS Redirect**: Access `http://ibntech.com` and verify automatic redirect to `https://ibntech.com`.
- [ ] **Trailing Slash Enforcement**: Access a content URL without a trailing slash and verify 301 redirect to the slashed canonical URL.
- [ ] **Core Content Types Load**: Verify Home / CMS pages, Blog listing & detail, Articles, Case Studies, eBooks, White Papers, Press Releases, Industry pages (`/industry/{slug}/`), Landing pages (`/lp/{slug}/`), Newsletter listing & detail.
- [ ] **Gated Downloads**: Case Study and eBook download flows create a lead and return/serve the PDF.
- [ ] **Custom / Error Pages**: Confirm branded 404 (and any static assets under `/uploads/web-img/` or `web-img/`) render correctly.
- [ ] **Compiled Assets**: Confirm CSS, Livewire interactions, and `intl-tel-input` country dropdowns work without console errors.
- [ ] **Health Endpoint**: Visit `https://ibntech.com/up` and confirm a successful health response.
- [ ] **robots.txt**: Visit `/robots.txt` and confirm expected production directives.

### Admin Panel & CMS Checklist

- [ ] **Filament Login**: Visit `https://ibntech.com/admin` and verify the IBNTECH Control login page renders with correct styling.
- [ ] **Dashboard Widgets**: Log in and verify content overview / recent activity / recent leads widgets load without error.
- [ ] **Website Settings**: Navigate to Website Settings; save a change; verify logo / favicon uploads land under `/uploads/...` and update on the frontend.
- [ ] **Queue Monitor**: Open Queue Monitor (administrator role) and confirm connection/backlog display.
- [ ] **Log Viewer**: Confirm application logs are readable from the admin panel when present.
- [ ] **Media Upload Smoke Test**: Upload a Blog featured image and a Case Study or eBook PDF larger than 2 MB. Confirm the `upload-file` request returns 200, the preview URL returns the file (not 404), and the PDF is not rejected with 422. See [Issue 10](#issue-10-admin-file-upload-returns-403-cloudflare-owasp), [Issue 11](#issue-11-upload-succeeds-but-the-preview-url-returns-404), and [Issue 12](#issue-12-pdf-or-large-file-upload-returns-422).
- [ ] **Old Submissions**: Confirm **Sales → Old Submissions** is visible and `/admin/old-submissions` loads. If the item is missing after deploy, run `php artisan filament:cache-components` (or `php artisan filament:optimize`) on the server. This list is read-only and does not affect live Form Submissions.

### Forms & Async Mail Verification

- [ ] **Contact Form**: Submit a test message. Confirm reCAPTCHA passes, success UI displays, record appears under Form Submissions / Leads, and email arrives at `MAIL_LEAD_NOTIFICATION_TO`.
- [ ] **Lead Form**: Submit and verify record + notification.
- [ ] **Newsletter Inquiry**: Submit email-only opt-in and verify record + notification.
- [ ] **eBook / Case Study Download Forms**: Complete gated download; verify lead capture and file delivery.

### Security Hardening Spot-Checks

- [ ] `APP_DEBUG=false`, `DEBUGBAR_ENABLED=false`, `TELESCOPE_ENABLED=false` (or Telescope gated).
- [ ] `.env` is not web-accessible. It lives in `ibntech-core/`, not in `public_html/`.
- [ ] Default seeder passwords changed.
- [ ] Production reCAPTCHA keys are hostname-correct.
- [ ] On HTTPS staging and production: `SESSION_ENCRYPT=true` and `SESSION_SECURE_COOKIE=true` (see [Session security](#session-security-local-vs-https-servers)).

---

## 9. Troubleshooting & Common Deployment Issues

### Issue 1: `Vite manifest not found at: .../public/build/manifest.json`

**Root Cause**: Frontend assets were not built prior to upload, or `public/build/` was omitted during transfer.

**Solution**:

1. Run `npm run build` on your local machine.
2. Upload the generated `public/build/` directory into `public_html/build/`.
3. Verify `public_html/build/manifest.json` exists.

---

### Issue 2: Broken Images / Uploaded Media 404 Errors

**Root Cause**: `MEDIA_ROOT` / `MEDIA_URL` misconfigured, uploads directory missing/unreadable, or media still on the legacy `public` disk.

**Solution**:

1. Confirm `.env` has the correct values for the environment (see [Section 3](#3-environment-configuration-env)).
2. Ensure the uploads directory exists and is readable/writable (`chmod -R 755` or `775`).
3. Clear and rebuild config cache after env changes:

```bash
php artisan config:clear
php artisan config:cache
```

4. If migrating legacy files:

```bash
php artisan media:migrate-to-uploads-disk --dry-run
php artisan media:migrate-to-uploads-disk
```

5. For Blog conversions still pending, ensure the queue worker is running with `--queue=media,default`.
6. Optional transition rewrite: `/storage/*` → `/uploads/*` (see Step 2).

---

### Issue 3: `500 Internal Server Error`

**Root Cause**: Permission error, missing `.env`, ungenerated `APP_KEY`, wrong `bootstrap-path.php` mapping, or missing PHP extension.

**Solution**:

1. Inspect `ibntech/storage/logs/laravel-*.log` (daily channel) or cPanel **Errors**.
2. If the log indicates a missing application key: `php artisan key:generate`.
3. Verify permissions: `chmod -R 775 storage bootstrap/cache`.
4. Ensure PHP version is **8.2 or 8.3** in MultiPHP Manager.
5. Confirm `bootstrap-path.php` returns the correct absolute path for the current host (a wrong path fails before Laravel can log usefully).

---

### Issue 4: Filament Admin Dashboard Appears Unstyled

**Root Cause**: Vite/Filament theme assets missing from `public_html/build/`, or Filament assets not upgraded after deploy.

**Solution**:

```bash
cd /home/ibntech/ibntech-core
php artisan filament:upgrade
php artisan optimize:clear
php artisan cms:optimize
php artisan filament:optimize
```

Also re-upload a fresh local `npm run build` output to `public_html/build/`.

---

### Issue 5: Form Submissions Fail or Emails Are Not Sending

**Root Cause**: SMTP credentials incorrect, `MAIL_LEAD_NOTIFICATION_TO` missing, reCAPTCHA failing, or queue worker not running.

**Solution**:

1. Confirm `.env` defines `MAIL_LEAD_NOTIFICATION_TO`, valid SMTP settings, and production reCAPTCHA keys.
2. Process the queue manually:

```bash
php artisan queue:work database --queue=media,default --once
```

3. Inspect failed jobs:

```bash
php artisan queue:failed
```

4. Check Filament Queue Monitor for backlog growth (`QUEUE_MONITOR_MAX`).

---

### Issue 6: Trailing Slash Infinite Redirect Loop

**Root Cause**: Conflict between server `.htaccess` trailing-slash *removal* and Laravel `EnsureTrailingSlash` *addition*.

**Solution**:

Use the production `.htaccess` pattern from [Step 2](#step-2-file-upload--directory-placement) that enforces (or at least does not strip) trailing slashes for application routes, while excluding `uploads`, `build`, `admin`, `livewire`, and static files.

---

### Issue 7: `Class "Imagick" not found` / Failed Media Conversions

**Root Cause**: Neither `imagick` nor a working `gd` extension is available for Spatie conversions.

**Solution**: Enable `gd` or `imagick` in MultiPHP extensions, then retry failed jobs:

```bash
php artisan queue:retry all
```

---

### Issue 8: Malformed Folders Named `C:\Users\...` in `public_html/` or Core Directory

**Root Cause**: A Windows-generated `bootstrap/cache/config.php` (or related cache files from `config:cache` / `cms:optimize`) was included in the deployment zip. Cached paths such as `view.compiled` and `logging.channels.daily.path` contain absolute Windows paths. On Linux, those strings are treated as single relative directory names, so Laravel creates folders literally named `C:\Users\...\storage\logs` and `C:\Users\...\storage\framework\views`.

**Solution**:

1. Exclude `bootstrap/cache/*.php` from every deployment zip (see [Section 4](#4-pre-deployment-local-preparation)).
2. On the server:

```bash
cd /home/devtech/ibntech-core
php artisan optimize:clear
php artisan cms:optimize
```

3. After caches are rebuilt with Linux paths, remove the malformed folders from `public_html/` and `ibntech-core/` via cPanel File Manager (they are not used by Laravel once the cache is correct).

**Prevention**: Never run `config:cache`, `route:cache`, `view:cache`, `cms:optimize`, or `optimize` locally before packaging a cPanel deployment.

---

### Issue 9: Telescope or Debugbar Interfering in Production

**Root Cause**: Dev tooling left enabled.

**Solution**:

```env
TELESCOPE_ENABLED=false
DEBUGBAR_ENABLED=false
APP_DEBUG=false
```

Then:

```bash
php artisan optimize:clear
php artisan config:cache
```

If Telescope must remain on, restrict access in `TelescopeServiceProvider::gate()` to trusted admin emails/IPs only.

---

### Issue 10: Admin file upload returns 403 (Cloudflare OWASP)

**Symptom**: Filament shows “failed to upload.” DevTools shows `POST /livewire-{hash}/upload-file` with **403**, `cf-mitigated: challenge`, and an HTML “Just a moment…” body. The same upload works locally. WordPress media uploads on `ibntech.com` still work.

**Root Cause**: The `ibntech.com` Cloudflare zone also proxies `dev.ibntech.com`. The **Cloudflare OWASP Core Ruleset** rule **949110: Inbound Anomaly Score Exceeded** (rule ID `6179ae15870a4bb7b2d480d4843b323c`) challenges the Livewire multipart upload. Confirmed on 9 Oct 2026, Ray ID `a47b49e1ee0085ff`, score 65. WordPress is exempt because the custom rules **Bypass wordpress rule** and **Allow WordPress AJAX** skip those paths. Livewire’s path is `/livewire-{hash}/upload-file` (a hyphen, not `/livewire/`). A skip expression that contains `/livewire/` does not match, so the challenge continues and `php artisan optimize` cannot clear it.

**Solution**: In **Security → WAF → Custom rules**, add a rule and place it **First**:

- **Expression**: `(http.host eq "dev.ibntech.com" and http.request.uri.path contains "upload-file")`
- **Action**: Skip → **All managed rules** (this includes OWASP rule 949110)

Leave the rest of the OWASP ruleset enabled. When this Laravel app is served on `ibntech.com`, add that hostname to the same expression. Do not use `/livewire/` in the path check.

A missing Security Event does not prove the rule matched. Events are sampled. The response must no longer contain `cf-mitigated: challenge`, and the request must return **200** with JSON.

---

### Issue 11: Upload succeeds but the preview URL returns 404

**Symptom**: `POST /livewire-{hash}/upload-file` returns **200**, then the admin preview requests `GET /uploads/pages/{slug}/{file}` and receives **404** with `Content-Type: text/html`. The file never appears in the browser.

**Root Cause**: The temporary upload is stored by Livewire. The preview URL is the public media URL. Apache serves `/uploads/...` only from `public_html/uploads/`. A relative `MEDIA_ROOT=public/uploads` on the server writes the file under `ibntech-core/public/uploads/`, which is not the document root. `php artisan optimize` caches that path until the config cache is rebuilt.

This is the same misconfiguration as [Issue 2](#issue-2-broken-images--uploaded-media-404-errors). A Content-Security-Policy `blob:` warning in the console is separate: it can hide the local thumbnail, but a 404 on `/uploads/...` means the saved file is not in the document root.

**Solution**:

1. Set the absolute root in that server’s `.env` (`/home/devtech/ibntech-core/.env` or `/home/ibntech/ibntech-core/.env`):

```env
MEDIA_DISK=media
MEDIA_ROOT=/home/devtech/public_html/uploads
MEDIA_URL=/uploads
```

Use `/home/ibntech/public_html/uploads` on production.

2. Rebuild the cached config on that server:

```bash
php artisan optimize:clear
php artisan cms:optimize
```

3. Confirm the file exists under `public_html/uploads/...` and that the same URL returns `Content-Type: image/png` (or `application/pdf`), not HTML.

If the console blocks a `blob:` thumbnail while the `/uploads/` file itself loads, the page `Content-Security-Policy` is missing `blob:`. That header is not set by this application or by `public_html/.htaccess`. It is added in Cloudflare (**Rules → Transform Rules → Modify Response Header**, or a Worker / Page Rule) or in the Apache virtual host. Zone-wide header rules apply to `dev.ibntech.com` as well as `ibntech.com`. Add `blob:` to the existing image and worker sources without replacing the rest of the policy:

```text
img-src 'self' https: data: blob:; worker-src 'self' blob:
```

The **Add security headers** managed transform does not set `img-src`.

---

### Issue 12: PDF or large-file upload returns 422

**Symptom**: A small image uploads, but a Case Study or eBook PDF (for example 4.1 MB) shows “failed to upload.” DevTools shows `POST /livewire-{hash}/upload-file` with **422** and `Content-Type: application/json`. There is no `cf-mitigated: challenge`.

**Root Cause**: PHP rejected the body before Livewire stored it. The usual cPanel values are `upload_max_filesize = 2M` and a small `post_max_size`. Laravel’s `file` rule then returns 422 with `The files.0 failed to upload.` The field limit (`maxSize(10240)`, 10 MB) and Livewire’s temporary limit (12 MB) are both higher than 2 MB, so the failure is the PHP INI, not the form rule.

**Solution**: In cPanel **MultiPHP INI Editor** for the domain’s PHP version:

```ini
upload_max_filesize = 12M
post_max_size = 16M
```

`post_max_size` must be larger than `upload_max_filesize`. Upload the same PDF again. The `upload-file` response should be **200** JSON. The 422 **Response** body confirms the cause when it says `The files.0 failed to upload.`

---

### Issue 13: Filament admin login loops or session does not persist

**Symptom**: `/admin` accepts credentials then returns to the login screen, or every click signs you out. Locally, the same `.env` may have worked on HTTPS but fails on `http://localhost`.

**Root Cause** (check in order):

1. **`SESSION_SECURE_COOKIE=true` while using HTTP** — Browsers withhold `Secure` cookies on cleartext sites. Use `false` or omit the variable for local HTTP; use `true` only when users reach the site over HTTPS.
2. **Missing `sessions` table** — Run `php artisan migrate` so the database session driver can store rows.
3. **Missing or rotated `APP_KEY`** — Required when `SESSION_ENCRYPT=true`. Run `php artisan key:generate` only on a new environment; rotating production `APP_KEY` invalidates existing encrypted data and sessions.

**Solution**: Match session variables to the environment table in [Session security (local vs HTTPS servers)](#session-security-local-vs-https-servers). After `.env` changes, run `php artisan optimize:clear` and `php artisan cms:optimize`. Confirm the session cookie in devtools (Secure on HTTPS servers, not required on local HTTP).

---

## 10. Production Deployment Checklist

Use this checklist for every production release.

### Phase 1: Pre-Deployment (Local)

- [ ] All automated tests pass (`php artisan test` / `composer test`).
- [ ] Code formatted (`./vendor/bin/pint` or `./vendor/bin/pint --test`).
- [ ] Fresh production asset bundle generated (`npm ci && npm run build`).
- [ ] Production dependencies installed (`composer install --no-dev --optimize-autoloader`).
- [ ] Deployment zip **excludes** `bootstrap/cache/*.php` and contains **no** locally generated Laravel cache files.
- [ ] Did **not** run `config:cache`, `cms:optimize`, or `optimize` locally before zipping.
- [ ] Backup created of production database (`mysqldump`) **and** `uploads/` media tree.
- [ ] Staging smoke-tested when the release includes schema or media changes.

### Phase 2: Deployment Execution (cPanel)

- [ ] Enable maintenance mode:

```bash
php artisan down --secret="ibn-deploy-2026"
```

  *(Bypass URL: `https://ibntech.com/{secret}` while down.)*

- [ ] Upload updated core files to `/home/devtech/ibntech-core/` (preserve `.env` and `storage/`).
- [ ] Upload updated Vite build to `public_html/build/`.
- [ ] Confirm `bootstrap-path.php` maps staging to `/home/devtech/ibntech-core` and production to `/home/ibntech/ibntech-core`.
- [ ] If the release added migrations: run them **after** deploy verify and DB backup (`artisan migrate --force` via one-time cPanel cron from `ibntech-core`, log `laravel-migration.log`; not part of `deploy.sh`). See [DEPLOYMENT-GitHub-GUIDE.md §21](DEPLOYMENT-GitHub-GUIDE.md#21-database-migrations).
- [ ] Execute media migration only if needed (`php artisan media:migrate-to-uploads-disk`).
- [ ] Verify permissions (`775` on `storage`, `bootstrap/cache`, and writable `uploads`).
- [ ] Clear any uploaded/stale cache, then rebuild on the server only (`php artisan optimize:clear`, then `php artisan cms:optimize`, `filament:optimize`).
- [ ] Restart queue workers (`php artisan queue:restart` or rely on cron `--stop-when-empty`).
- [ ] Disable maintenance mode (`php artisan up`).

**Note:** Deploy maintenance (`artisan down` / `up` and `storage/framework/maintenance.php`) is separate from **Maintenance Mode** in Filament (`website_settings.maintenance_enabled`). The panel toggle does not run those Artisan commands. If editors enabled CMS maintenance for content work, turn it off under **Administration → Maintenance Mode** after verification.

### Phase 3: Post-Deployment Verification

- [ ] Verify homepage and key content modules load under HTTPS.
- [ ] Log into Filament admin (`/admin`) with a non-default password account.
- [ ] Submit a test Contact form and verify queued mail delivery.
- [ ] Upload/replace a media asset and confirm `/uploads/...` URLs work.
- [ ] Check `storage/logs/laravel-*.log` for new exceptions.
- [ ] Confirm Queue Monitor backlog is draining.

---

## 11. Future Updates, Maintenance & Backups

### Git deploy and database migrations (normal releases)

Day-to-day releases use Git and cPanel **Deploy HEAD**, which runs [`deploy.sh`](deploy.sh) via [`.cpanel.yml`](../.cpanel.yml). That script updates code, Composer dependencies, and Linux caches. It **does not** run database migrations.

When a release adds files under `database/migrations/`:

1. Deploy to **staging** and verify the site.
2. Back up the **staging** database.
3. Run migrations on staging (cPanel cron from `ibntech-core`, or SSH `migrate.sh`). See [DEPLOYMENT-GitHub-GUIDE.md §21](DEPLOYMENT-GitHub-GUIDE.md#21-database-migrations).
4. Verify staging again, then deploy **production** and verify.
5. Back up the **production** database.
6. Run production migrations (separate cron or `migrate.sh --approve --production`).
7. Remove or disable the migration cron after the log shows success.

**Staging migration cron** (one-time job; use `--force`; delete cron after success):

```bash
cd /home/devtech/ibntech-core && /usr/local/bin/ea-php84 artisan migrate --force >> /home/devtech/laravel-migration.log 2>&1
```

**Production migration cron** (after staging is verified):

```bash
cd /home/ibntech/ibntech-core && /usr/local/bin/ea-php84 artisan migrate --force >> /home/ibntech/laravel-migration.log 2>&1
```

Log file: `/home/{account}/laravel-migration.log`. Prefer `migrate:status` in the same job or in Terminal before `--force` (examples in the GitHub guide).

If you use cron for migrations and not `migrate.sh`, rebuild caches afterward:

```bash
cd /home/ibntech/ibntech-core && /usr/local/bin/ea-php84 artisan optimize:clear && /usr/local/bin/ea-php84 artisan cms:optimize
```

### Updating Code on Production (manual / legacy checklist)

Automated Git deploy replaces most of this list. Use it for understanding or one-off manual work. Migrations remain a **separate** step after deploy (see above).

```bash
cd /home/ibntech/ibntech-core

# 1. Put application into maintenance mode
php artisan down --secret="ibn-maintenance-key"

# 2. Upload updated files / pull git changes (preserve .env, storage/, and public uploads)
# Prefer: cPanel Deploy HEAD → deploy.sh

# 3–4. Composer, assets: handled by deploy.sh on Git deploy

# 5. Run database migrations (separate step — cron or migrate.sh, not deploy.sh)
php artisan migrate --force

# 6. Clear and rebuild framework caches
php artisan optimize:clear
php artisan cms:optimize
php artisan filament:upgrade
php artisan filament:optimize

# 7. Signal queue workers to restart
php artisan queue:restart

# 8. Bring application back online
php artisan up
```

### Automated Database Backup Strategy

Set up automated daily database backups via cPanel Cron Job (or cPanel Backup / JetBackup):

```bash
mkdir -p /home/ibntech/deploy-backups
mysqldump -u cpaneluser_ibnuser -p'SecureProductionPassword123!' cpaneluser_ibntech | gzip > /home/ibntech/deploy-backups/db_backup_$(date +\%Y\%m\%d_\%H\%M\%S).sql.gz
```

Also back up the media tree independently — databases do not contain binary uploads:

```bash
tar -czf /home/ibntech/deploy-backups/uploads_$(date +\%Y\%m\%d).tar.gz -C /home/ibntech/public_html uploads
```

Retain off-site copies (external storage / object storage) for disaster recovery.

### Log Maintenance & Cleanup

- Application logging defaults to the **daily** channel (`LOG_CHANNEL=daily`). Tune retention with `LOG_DAILY_DAYS` (example production value: `14`).
- Use the Filament Log Viewer to inspect or clear noisy logs when needed.
- If Telescope is enabled temporarily for an investigation, prune regularly (`php artisan telescope:prune`).

### Media & Deploy Hygiene

- Never wipe `public_html/uploads` during releases.
- Keep `MEDIA_ROOT` outside release-temporary directories if you adopt a releases/ symlink deploy style later.
- After changing any `MEDIA_*` or mail/queue env vars, always rebuild config cache.

---

## 12. Historical Old Submissions CSV import

This import loads Elementor form-export CSVs into the dedicated `old_submissions` table. It **does not** write to live `form_submissions`, contact the old WordPress site, or modify the CSV files.

### Where to upload the CSV files

Upload the exports **only** to Laravel private storage (outside the public web root):

```text
{laravel-root}/storage/app/old-submissions/*.csv
```

Examples:

| Environment | Laravel root | CSV directory |
|---|---|---|
| Local | project root | `storage/app/old-submissions/` |
| Staging | `/home/devtech/ibntech-core` | `/home/devtech/ibntech-core/storage/app/old-submissions/` |
| Production | `/home/ibntech/ibntech-core` | `/home/ibntech/ibntech-core/storage/app/old-submissions/` |

Do **not** place these files under `public/`, `public_html/`, or `uploads/`. They contain personal form data and must stay gitignored. Only `.csv` files in that directory are processed.

Create the directory if it does not exist (`mkdir -p storage/app/old-submissions`) and set the same writable permissions used for `storage/` (`775` on the `storage` tree).

### Exact import command

From the Laravel application root (not `public_html`):

```bash
php artisan old-submissions:import
```

cPanel / staging PHP binary example:

```bash
cd /home/devtech/ibntech-core && /usr/local/bin/ea-php84 artisan old-submissions:import > /home/devtech/old-submissions-import.log 2>&1
```

Optional path argument (directory or a single CSV):

```bash
php artisan old-submissions:import storage/app/old-submissions
```

### Dry-run first (no database writes)

Always run a dry-run on staging/production before the real import:

```bash
php artisan old-submissions:import --dry-run
```

```bash
cd /home/devtech/ibntech-core && /usr/local/bin/ea-php84 artisan old-submissions:import --dry-run > /home/devtech/old-submissions-dry-run.log 2>&1
```

The command prints CSV files, rows read, **Would create**, **Skipped (already imported)**, and **Failed**. Dry-run does not insert, update, or delete rows.

### How to verify imported record counts

1. Compare the dry-run / import table to the database:

```bash
php artisan tinker --execute="echo App\\Models\\OldSubmission::query()->count();"
```

2. In Filament: **Sales → Old Submissions** (`/admin/old-submissions`). The list is searchable, filterable, and paginated. Open a row to view the original exported fields.

3. Confirm live submissions are unchanged:

```bash
php artisan tinker --execute="echo App\\Models\\Lead::query()->count();"
```

`Lead` maps to `form_submissions`. That count must not change because of this import.

### Safe to run repeatedly (idempotent)

Each Elementor **Submission ID** is stored as unique `external_submission_id`. Re-running the command **skips** IDs that already exist and will not create duplicates. You can upload additional CSV files later and run the import again; only new IDs are inserted.

Form-specific extra columns do not need a code change: they are stored in the JSON `fields` column. Every export must still include Elementor **Submission ID** and **Created At** (`Y-m-d H:i:s`).

Do **not** schedule this as a permanent every-minute cron. If you must run it without SSH, use a one-time cPanel cron, inspect the log, then delete the cron job.

---

<div align="center">

**IBN Technologies Deployment Documentation** · Built for Laravel 12, Filament v5 & Livewire v4

</div>
