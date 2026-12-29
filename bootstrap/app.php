<?php

use App\Http\Middleware\CaptureIncomingUtmParameters;
use App\Http\Middleware\EnsureTrailingSlash;
use App\Http\Middleware\PublishDueScheduledEditorialContent;
use App\Http\Middleware\PreventAuthenticatedPublicCache;
use App\Http\Middleware\PreventPublicAccessDuringMaintenance;
use App\Http\Middleware\RedirectStoredContentPaths;
use App\Http\Middleware\TrackPublicPageView;
use Illuminate\Console\Scheduling\Schedule;
use Illuminate\Foundation\Application;
use Illuminate\Foundation\Configuration\Exceptions;
use Illuminate\Foundation\Configuration\Middleware;

return Application::configure(basePath: dirname(__DIR__))
    ->withRouting(
        web: __DIR__.'/../routes/web.php',
        commands: __DIR__.'/../routes/console.php',
        health: '/up',
    )
    ->withSchedule(function (Schedule $schedule): void {
        $schedule->command('content:publish-scheduled')->everyMinute()->withoutOverlapping();

        if (env('QUEUE_CONNECTION', 'database') === 'database') {
            $schedule
                ->command(sprintf(
                    'queue:monitor %s:%s --max=%d',
                    env('QUEUE_CONNECTION', 'database'),
                    env('DB_QUEUE', 'default'),
                    (int) env('QUEUE_MONITOR_MAX', 100),
                ))
                ->everyMinute();
        }

        $schedule->command('health:signal-scheduler')->everyMinute()->withoutOverlapping();
        $schedule->command('health:snapshot')->everyFiveMinutes()->withoutOverlapping();
    })
    ->withMiddleware(function (Middleware $middleware): void {
        $middleware->encryptCookies(except: [
            'ibn_cookie_consent',
        ]);
        $middleware->validateCsrfTokens(except: [
            'cookie-consent',
        ]);
        $middleware->append(EnsureTrailingSlash::class);
        $middleware->web(append: [
            PublishDueScheduledEditorialContent::class,
            PreventPublicAccessDuringMaintenance::class,
            RedirectStoredContentPaths::class,
            CaptureIncomingUtmParameters::class,
            TrackPublicPageView::class,
            PreventAuthenticatedPublicCache::class,
        ]);
    })
    ->withExceptions(function (Exceptions $exceptions): void {
        //
    })->create();
