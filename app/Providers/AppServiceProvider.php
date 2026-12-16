<?php

namespace App\Providers;

use App\Listeners\NotifyOnQueueBusy;
use App\Listeners\QueueMaintenanceBypassCookieForAdministrator;
use App\Mail\OutgoingMailLogTracker;
use App\Models\Article;
use App\Models\Blog;
use App\Models\CaseStudy;
use App\Models\Category;
use App\Models\Ebook;
use App\Models\Industry;
use App\Models\LandingPage;
use App\Models\Newsletter;
use App\Models\Page;
use App\Models\PressRelease;
use App\Models\SeoMeta;
use App\Models\Testimonial;
use App\Models\WebsiteSetting;
use App\Models\WhitePaper;
use App\Observers\BlogSearchPlainObserver;
use App\Observers\ContentSlugRedirectObserver;
use App\Observers\EditorialCategoryObserver;
use App\Observers\EditorialPublicationObserver;
use App\Observers\MediaLibraryReferenceMediaObserver;
use App\Observers\MediaLibraryReferenceModelObserver;
use App\Observers\PublicContentCacheObserver;
use App\Observers\SeoMetaObserver;
use App\Observers\SeoMetableComputedMetadataObserver;
use App\Observers\SitemapCacheObserver;
use App\Support\MediaLibrary\MediaLibraryUsage;
use App\Routing\UrlGenerator;
use App\Services\Analytics\PageViewTracker;
use App\Services\CookieConsent\CookieConsentRepository;
use App\Services\EmailLogService;
use App\Services\PublicContent\PublicContentCacheService;
use App\Services\SeoService;
use App\Services\SmtpSettingService;
use App\Services\WebsiteSettingService;
use App\Support\AdminToolbar\AdminToolbar;
use App\Support\Cloudflare\CloudflareProxies;
use App\Support\EditorialPublication;
use App\Support\Health\ApplicationHttpProbe;
use App\Support\Health\DatabaseConnectivityProbe;
use App\Support\Health\LaravelApplicationHttpProbe;
use App\Support\Health\LaravelDatabaseConnectivityProbe;
use App\Support\Health\StreamTlsCertificateProbe;
use App\Support\Health\TlsCertificateProbe;
use App\Support\Mail\SmtpExceptionSanitizer;
use App\Support\MediaLibrary\LegacyMediaColumns;
use App\Support\Users\AdministratorAccessAudit;
use App\Support\Users\PasswordPolicy;
use Spatie\MediaLibrary\MediaCollections\Models\Media;
use Illuminate\Auth\Events\Login;
use Illuminate\Http\Middleware\TrustProxies;
use Illuminate\Http\Request;
use Illuminate\Queue\Events\JobFailed;
use Illuminate\Queue\Events\JobProcessing;
use Illuminate\Queue\Events\QueueBusy;
use Illuminate\Support\Facades\Event;
use Illuminate\Support\Facades\Log;
use Illuminate\Support\Facades\Mail;
use Illuminate\Support\Facades\View;
use Illuminate\Support\ServiceProvider;

class AppServiceProvider extends ServiceProvider
{
    /**
     * Register any application services.
     */
    public function register(): void
    {
        $this->app->singleton('url', function ($app) {
            $routes = $app['router']->getRoutes();
            $app->instance('routes', $routes);

            return new UrlGenerator(
                $routes,
                $app->rebinding('request', function ($app, $request) {
                    $app['url']->setRequest($request);
                }),
                $app['config']['app.asset_url']
            );
        });

        $this->app->singleton(SeoService::class, fn () => new SeoService);
        $this->app->singleton(WebsiteSettingService::class, fn () => new WebsiteSettingService);
        $this->app->singleton(OutgoingMailLogTracker::class);
        $this->app->singleton(SmtpSettingService::class);
        $this->app->singleton(EmailLogService::class);

        // The trailing-slash middleware duplicates the request before routing,
        // so handle() and the later terminating callback must share this instance.
        $this->app->singleton(PageViewTracker::class);
        $this->app->bind(ApplicationHttpProbe::class, LaravelApplicationHttpProbe::class);
        $this->app->bind(TlsCertificateProbe::class, StreamTlsCertificateProbe::class);
        $this->app->bind(DatabaseConnectivityProbe::class, LaravelDatabaseConnectivityProbe::class);
    }

    /**
     * Bootstrap any application services.
     */
    public function boot(): void
    {
        PasswordPolicy::register();
        LegacyMediaColumns::register();
        $this->warnLegacyAdministratorConfiguration();

        $this->trustCloudflareProxies();
        $this->registerContentSlugRedirectObservers();
        SeoMeta::observe(SeoMetaObserver::class);

        $this->app->terminating(function (): void {
            $this->app->make(PageViewTracker::class)->flush();
        });

        Mail::extend(SmtpSettingService::TRANSPORT, function () {
            return app(SmtpSettingService::class)->createConfiguredTransport();
        });

        try {
            app(SmtpSettingService::class)->applyToRuntimeConfig();
        } catch (\Throwable) {
            // SMTP settings table may not exist yet during early setup.
        }

        Event::listen(Login::class, QueueMaintenanceBypassCookieForAdministrator::class);

        Event::listen(JobProcessing::class, function (): void {
            try {
                app(SmtpSettingService::class)->applyToRuntimeConfig();
            } catch (\Throwable) {
                // Keep queue workers running even if SMTP settings cannot be loaded.
            }
        });

        // Filament Content Builder RichEditor state is TipTap JSON. Nested lists
        // produce Livewire paths deeper than the default payload.max_nesting_depth.
        config(['livewire.payload.max_nesting_depth' => 50]);

        WebsiteSetting::saved(function (): void {
            try {
                app(CookieConsentRepository::class)->forget();
            } catch (\Throwable) {
                // Cookie tables may not exist during early setup.
            }
        });

        View::composer(['layouts.app', 'layouts.landing', 'layouts.header', 'layouts.footer', 'newsletters.partials.footer'], function ($view): void {
            try {
                $websiteSettings = app(WebsiteSettingService::class)->get();
            } catch (\Throwable) {
                $websiteSettings = null;
            }

            $view->with('websiteSettings', $websiteSettings);
        });

        View::composer(['layouts.app', 'layouts.landing'], function ($view): void {
            $view->with('seo', app(SeoService::class)->current());
            $view->with('cmsPreview', (bool) request()->attributes->get('cmsPreview', false));
            $view->with('adminToolbar', AdminToolbar::forView($view->getData()));
        });

        $this->registerSitemapCacheObservers();
        $this->registerPublicContentCacheObservers();
        $this->registerEditorialObservers();
        $this->registerSeoMetableComputedMetadataObservers();
        $this->registerMediaLibraryReferenceObservers();

        Event::listen(JobFailed::class, function (JobFailed $event): void {
            Log::error('Queue job failed.', [
                'connection' => $event->connectionName,
                'queue' => $event->job->getQueue(),
                'job' => $event->job->resolveName(),
                'job_id' => $event->job->getJobId(),
                'exception' => $event->exception::class,
                'message' => app(SmtpExceptionSanitizer::class)->sanitize($event->exception->getMessage()),
            ]);
        });

        Event::listen(QueueBusy::class, NotifyOnQueueBusy::class);
    }

    private function registerContentSlugRedirectObservers(): void
    {
        foreach ([Page::class, Industry::class, LandingPage::class, Newsletter::class] as $model) {
            $model::observe(ContentSlugRedirectObserver::class);
        }
    }

    private function registerEditorialObservers(): void
    {
        Blog::observe(BlogSearchPlainObserver::class);

        foreach (EditorialPublication::models() as $model) {
            $model::observe(EditorialPublicationObserver::class);
            $model::observe(EditorialCategoryObserver::class);
        }
    }

    private function registerMediaLibraryReferenceObservers(): void
    {
        $mediaClass = config('media-library.media_model', Media::class);
        $mediaClass::observe(MediaLibraryReferenceMediaObserver::class);

        $referencers = array_merge(
            MediaLibraryUsage::contentModels(),
            [
                Page::class,
                Industry::class,
                LandingPage::class,
                Newsletter::class,
                Testimonial::class,
                WebsiteSetting::class,
                SeoMeta::class,
            ],
        );

        foreach (array_unique($referencers) as $model) {
            $model::observe(MediaLibraryReferenceModelObserver::class);
        }
    }

    private function registerSeoMetableComputedMetadataObservers(): void
    {
        foreach (
            [
                Page::class,
                Industry::class,
                LandingPage::class,
                Newsletter::class,
                Blog::class,
                Article::class,
                CaseStudy::class,
                Ebook::class,
                WhitePaper::class,
                PressRelease::class,
            ] as $model
        ) {
            $model::observe(SeoMetableComputedMetadataObserver::class);
        }
    }

    private function registerPublicContentCacheObservers(): void
    {
        foreach (PublicContentCacheService::cachedModels() as $model) {
            $model::observe(PublicContentCacheObserver::class);
        }
    }

    private function registerSitemapCacheObservers(): void
    {
        $models = [
            Page::class,
            Blog::class,
            Article::class,
            CaseStudy::class,
            Ebook::class,
            WhitePaper::class,
            PressRelease::class,
            Industry::class,
            LandingPage::class,
            Newsletter::class,
            Category::class,
            SeoMeta::class,
            WebsiteSetting::class,
        ];

        foreach ($models as $model) {
            $model::observe(SitemapCacheObserver::class);
        }
    }

    /**
     * Trust only Cloudflare's published ranges, and only after config is loaded.
     * The middleware callback in bootstrap/app.php runs before config exists.
     */
    private function warnLegacyAdministratorConfiguration(): void
    {
        if ($this->app->runningUnitTests()) {
            return;
        }

        try {
            $audit = app(AdministratorAccessAudit::class);
        } catch (\Throwable) {
            return;
        }

        $legacy = $audit->legacyEmails();

        if ($this->app->environment('production') && $legacy !== []) {
            Log::warning('CMS_LEGACY_SUPER_ADMIN_EMAILS is non-empty in production. Administrator access bypasses the users.role column.', [
                'legacy_email_count' => count($legacy),
            ]);
        }
    }

    private function trustCloudflareProxies(): void
    {
        if (! CloudflareProxies::enabled()) {
            return;
        }

        TrustProxies::at(CloudflareProxies::ranges());
        TrustProxies::withHeaders(
            Request::HEADER_X_FORWARDED_FOR
            | Request::HEADER_X_FORWARDED_HOST
            | Request::HEADER_X_FORWARDED_PORT
            | Request::HEADER_X_FORWARDED_PROTO,
        );
    }
}
