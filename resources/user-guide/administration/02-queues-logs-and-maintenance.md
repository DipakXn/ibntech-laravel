---
title: Queues, logs, and maintenance
group: Administration
summary: Inspect failed jobs, read application logs, clear cache, and take the public site offline for maintenance without touching content.
sort: 20
keywords: queue, failed job, log viewer, cache, cache management, compiled views, QUEUE_MONITOR_MAX, QUEUE_BUSY_ALERT_TO, website health, scheduler, ssl, maintenance mode, bypass, emergency
---

These screens are administrator-only. None of them deletes CMS content.

## Queue monitor

Open **Administration → Queue monitor**.

The page shows the database queue backlog, reserved jobs, failed jobs, and the monitoring threshold from `QUEUE_MONITOR_MAX`.

1. **Refresh** reloads the counts.
2. **Restart workers** signals long-running workers to exit after their current job (for example after a deploy). This does not start or stop processes on the server by itself.
3. **Retry all failed** re-queues every row in the failed jobs table.
4. **Flush failed jobs** deletes every failed-job record without re-queuing.
5. **Clear pending jobs** removes all pending, delayed, and reserved rows from every queue lane in the database `jobs` table.
6. Expand a failed job to read its exception. **Retry** or **Delete** affects one failed job only.
7. **Clear queue** on a backlog row clears that queue name only (same effect as **Clear pending jobs**, but scoped).

Each destructive action asks for confirmation. Other jobs, sessions, cache, and CMS records stay as they are unless you clear a specific queue.

Form notification mail uses two queue steps: a `SendLeadSubmissionNotification` job, then a separate queued mail job. Media conversions use the `media` queue. A worker for that queue needs a long timeout because image conversions are slow.

When the monitored queue hits `QUEUE_MONITOR_MAX`, the scheduler raises a busy event. Administrators can receive a rate-limited email (see `QUEUE_BUSY_ALERT_TO` and `QUEUE_BUSY_ALERT_THROTTLE_MINUTES` in the environment reference).

If the backlog stays high, the server worker is not running. The panel can retry a failed job or clear a stuck queue; it does not replace a stopped worker.

## Application logs

Open **Administration → Application logs**.

1. Filter the file list by name or date. Daily files look like `laravel-YYYY-MM-DD.log`.
2. Select a file.
3. Search the message text, or limit the levels.
4. Switch between **Parsed** entries and **Raw log**.
5. Large files are scanned from the newest portion only. The file on disk is not modified.

Use this after a failed queue retry or a public error. Telescope, when enabled, is a separate developer tool and is also limited to administrators.

## Cache Management

Open **Administration → Cache Management**. Monitor and manage application, framework, and sitemap caches. Each action asks you to confirm.

The page also shows the cache store name and whether a route or configuration cache file exists. That status is read-only.

| Action | Effect |
|---|---|
| Clear Sitemap Cache | Drops cached XML. The next sitemap request builds it again. |
| Clear Application Cache | Empties the application cache store, including sitemap XML, cached settings, the cookie-consent snapshot, and rate-limit counters. Sessions, jobs, content, and cache locks stay. |
| Clear View Cache | Deletes compiled Blade templates so the next request compiles them again. |
| Clear Route Cache | Deletes the cached route file. Routes are not rebuilt. |
| Clear Configuration Cache | Deletes the cached configuration file. Configuration is not rebuilt. |
| Clear All Application Cache | Clears configuration, routes, compiled views, and the application cache, in that order. If one step fails, it stops and names that step. |

The public-site toolbar **Clear cache** button asks for confirmation, then runs only the application-cache clear, and only for administrators.

Run these after a deploy or after a settings change that still looks stale. They do not rebuild configuration, routes, or views, they do not move content to trash, and they do not purge Cloudflare. Cloudflare is a separate screen.

Do not confuse **Cache Management** with **Maintenance Mode**. Cache actions refresh framework caches. Maintenance Mode hides the public website behind a standalone maintenance page until you turn it off.

## Maintenance Mode

Open **Administration → Maintenance Mode**. The screen is also linked from the public-site administrator toolbar as **Maintenance Mode**.

Only administrators can open this screen. Turning maintenance on asks you to confirm first. Disabling saves immediately.

| State | What visitors see | What administrators see |
|---|---|---|
| Off | The normal public website | The normal public website and this panel |
| On | A branded **503** maintenance page (no site header or footer) | The public website and this panel still work for signed-in administrators |

Maintenance is stored in website settings (`maintenance_enabled`). It survives an application-cache clear. **Website settings** cannot change this flag; use **Maintenance Mode** only.

### What stays available while maintenance is on

These public routes are excluded from the maintenance page:

- Health check (`/up`)
- CMS sign-in (`/ibn-tech-cms-login`) and password reset
- API routes under `/api`
- The admin panel (`/admin` and its routes use a separate middleware stack)
- Livewire requests needed for sign-in (other guest Livewire updates stay blocked)

### Emergency bypass URL and cookie

When you enable maintenance, the success notification shows an **emergency bypass URL** (a random path on this site, for example `https://yoursite.example/AbCdEf123...`). **Bookmark that link** for production. Share it only with other administrators.

That URL is not the same as deploy-time `php artisan down` bypass links. This CMS toggle does not write `storage/framework/down` or call `php artisan down`.

How bypass works:

1. **Secret URL** — Anyone who opens the bypass URL once gets a `laravel_maintenance` cookie and can browse the public site until the cookie expires (12 hours), even without signing in. Treat the URL like a password.
2. **Enabling administrator** — Your browser receives the same bypass cookie when you turn maintenance on, in addition to session access.
3. **Sign-in during maintenance** — When an administrator signs in at the CMS login page while maintenance is on, the application queues the same bypass cookie on the next response so a later public visit does not require the secret URL.

Signed-in administrators can always browse the public site during maintenance through their session, even without the cookie.

When you disable maintenance, the stored bypass secret is cleared. The old bypass URL stops working.

While maintenance is on, **Website health** may show a **Warning** because the public HTTP check sees **503**. That is expected until you disable maintenance.

## Website health

Open **Administration → Website health**.

The page reports whether the public site responded, whether the database responded, whether storage is writable, how much disk space is free, whether the scheduler and queue worker have checked in, certificate expiry for an HTTPS application URL, the application environment, and recent error lines from the application log. It also keeps the last checks so you can see a failure and a recovery.

**Run check** records one new snapshot. It does not clear cache, change maintenance mode, retry jobs, delete files, or restart anything. The button waits while that request is running, and a second request is ignored until the first one finishes. A check also cannot be started again for 30 seconds.

Status meanings:

| Status | Meaning |
|---|---|
| Healthy | The check passed. |
| Warning | Something needs attention, such as a full disk trend, a failed job, a certificate inside 14 days, or maintenance mode answering the public site. |
| Critical | The check failed. A missing scheduler signal, a site that did not respond, or a certificate that failed verification is critical. |
| Not applicable | The check does not apply here. Local HTTP has no SSL check. The sync queue driver does not use a worker. |
| Unknown | The check could not be measured. |

The scheduler row stays critical until the server runs `php artisan schedule:run` every minute. The queue worker row stays a warning until a worker processes the single signal job. Those are server processes. This screen does not start them. Clearing the application cache does not reset those signals.

The certificate check verifies the certificate presented for the application hostname. On a site behind Cloudflare, that is usually the edge certificate. A failed verification is reported as critical. The check does not turn verification off to inspect an untrusted certificate.
