<?php

namespace Tests\Feature;

use App\Filament\Auth\Login;
use App\Filament\Pages\MaintenanceMode as MaintenanceModePage;
use App\Filament\Pages\WebsiteSettings;
use App\Listeners\QueueMaintenanceBypassCookieForAdministrator;
use App\Models\Page;
use App\Models\User;
use App\Models\WebsiteSetting;
use App\Services\MaintenanceMode;
use App\Services\WebsiteSettingService;
use Filament\Actions\Action;
use Illuminate\Auth\Events\Login as LoginEvent;
use App\Support\Maintenance\MaintenanceModeBypassCookie;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Support\Carbon;
use Illuminate\Support\Facades\Cache;
use Livewire\Livewire;
use Livewire\Mechanisms\HandleRequests\EndpointResolver;
use Tests\TestCase;

class MaintenanceModeTest extends TestCase
{
    use RefreshDatabase;

    protected function setUp(): void
    {
        parent::setUp();

        $this->withoutVite();
    }

    protected function tearDown(): void
    {
        Carbon::setTestNow();

        parent::tearDown();
    }

    public function test_guests_cannot_open_maintenance_mode_settings(): void
    {
        $this->get('/admin/maintenance-mode')
            ->assertRedirect('/'.Login::ROUTE_PATH);
    }

    public function test_authors_cannot_open_maintenance_mode_settings(): void
    {
        $author = User::factory()->create([
            'role' => User::ROLE_AUTHOR,
        ]);

        $this->actingAs($author)
            ->get('/admin/maintenance-mode')
            ->assertForbidden();
    }

    public function test_administrators_can_open_maintenance_mode_settings(): void
    {
        $admin = $this->administrator();

        $this->assertSame('Administration', MaintenanceModePage::getNavigationGroup());
        $this->assertSame('Maintenance Mode', MaintenanceModePage::getNavigationLabel());
        $this->assertSame('maintenance-mode', MaintenanceModePage::getSlug());

        $this->actingAs($admin)
            ->get('/admin/maintenance-mode')
            ->assertOk()
            ->assertSee('Maintenance Mode')
            ->assertSee('Current status')
            ->assertSee('Disabled')
            ->assertSee('Maintenance mode');
    }

    public function test_enabling_maintenance_requires_confirmation_and_persists_through_cache_clears(): void
    {
        $admin = $this->administrator();
        $this->actingAs($admin);

        $component = Livewire::test(MaintenanceModePage::class)
            ->set('data.maintenance_enabled', true)
            ->call('save');

        $action = $component->instance()->getMountedAction();

        $this->assertInstanceOf(Action::class, $action);
        $this->assertTrue($action->isConfirmationRequired());
        $this->assertSame('Enable maintenance mode?', (string) $action->getModalHeading());
        $this->assertFalse(app(MaintenanceMode::class)->enabled());

        $component->call('callMountedAction')
            ->assertNotified('Maintenance mode enabled');

        $secret = app(MaintenanceMode::class)->bypassSecret();
        $this->assertIsString($secret);
        $this->assertNotSame('', $secret);
        $this->assertTrue(app(MaintenanceMode::class)->enabled());
        $this->assertTrue((bool) WebsiteSetting::query()->value('maintenance_enabled'));

        $stale = WebsiteSetting::query()->first();
        $stale->maintenance_enabled = false;
        Cache::forever(WebsiteSettingService::CACHE_KEY, $stale);

        $this->assertTrue(app(MaintenanceMode::class)->enabled());

        Cache::flush();

        $this->assertTrue(app(MaintenanceMode::class)->enabled());
        $this->assertTrue((bool) WebsiteSetting::query()->value('maintenance_enabled'));
    }

    public function test_disabling_maintenance_saves_without_confirmation(): void
    {
        $admin = $this->administrator();
        app(MaintenanceMode::class)->set(true, $admin);
        $this->actingAs($admin);

        $component = Livewire::test(MaintenanceModePage::class)
            ->set('data.maintenance_enabled', false)
            ->call('save')
            ->assertNotified('Maintenance mode disabled');

        $this->assertNull($component->instance()->getMountedAction());
        $this->assertFalse(app(MaintenanceMode::class)->enabled());
        $this->assertNull(WebsiteSetting::query()->value('maintenance_bypass_secret'));
    }

    public function test_enabling_maintenance_generates_secret_and_disabling_clears_it(): void
    {
        $admin = $this->administrator();
        $maintenance = app(MaintenanceMode::class);

        $maintenance->set(true, $admin);
        $firstSecret = $maintenance->bypassSecret();
        $this->assertIsString($firstSecret);

        $maintenance->set(true, $admin);
        $this->assertSame($firstSecret, $maintenance->bypassSecret());

        $maintenance->set(false, $admin);
        $this->assertNull($maintenance->bypassSecret());
        $this->assertNull(WebsiteSetting::query()->value('maintenance_bypass_secret'));
    }

    public function test_guest_can_use_bypass_secret_url_to_reach_the_public_site(): void
    {
        $this->homePage();
        app(MaintenanceMode::class)->set(true, $this->administrator());
        $secret = app(MaintenanceMode::class)->bypassSecret();
        $this->assertIsString($secret);

        $this->get('/')->assertServiceUnavailable();

        $redirect = $this->get('/'.$secret);
        $redirect->assertRedirect();
        $redirect->assertCookie('laravel_maintenance');

        $bypassCookie = $redirect->getCookie('laravel_maintenance');
        $this->assertNotNull($bypassCookie);

        $this->withCookie($bypassCookie->getName(), $bypassCookie->getValue())
            ->get('/')
            ->assertOk()
            ->assertSee('site-ibn-header', false)
            ->assertDontSee('We\'ll Be Back Soon!', false);
    }

    public function test_guest_with_a_valid_bypass_cookie_can_browse_the_public_site(): void
    {
        $this->homePage();
        app(MaintenanceMode::class)->set(true, $this->administrator());
        $secret = app(MaintenanceMode::class)->bypassSecret();
        $this->assertIsString($secret);

        $cookie = MaintenanceModeBypassCookie::create($secret);

        $this->withCookie($cookie->getName(), $cookie->getValue())
            ->get('/')
            ->assertOk()
            ->assertSee('site-ibn-header', false)
            ->assertDontSee('We\'ll Be Back Soon!', false);
    }

    public function test_bypass_cookie_rejects_payload_after_one_hour(): void
    {
        $this->homePage();
        app(MaintenanceMode::class)->set(true, $this->administrator());
        $secret = app(MaintenanceMode::class)->bypassSecret();
        $this->assertIsString($secret);

        Carbon::setTestNow(now());

        $cookie = MaintenanceModeBypassCookie::create($secret);

        Carbon::setTestNow(now()->addMinutes(MaintenanceMode::BYPASS_COOKIE_TTL_MINUTES + 1));

        $this->withCookie($cookie->getName(), $cookie->getValue())
            ->get('/')
            ->assertServiceUnavailable()
            ->assertSee('We\'ll Be Back Soon!', false);
    }

    public function test_bypass_cookie_honors_one_hour_ttl_while_valid(): void
    {
        $this->homePage();
        app(MaintenanceMode::class)->set(true, $this->administrator());
        $secret = app(MaintenanceMode::class)->bypassSecret();
        $this->assertIsString($secret);

        Carbon::setTestNow(now());

        $cookie = MaintenanceModeBypassCookie::create($secret);

        Carbon::setTestNow(now()->addMinutes(MaintenanceMode::BYPASS_COOKIE_TTL_MINUTES - 1));

        $this->withCookie($cookie->getName(), $cookie->getValue())
            ->get('/')
            ->assertOk()
            ->assertSee('site-ibn-header', false)
            ->assertDontSee('We\'ll Be Back Soon!', false);
    }

    public function test_bypass_cookie_from_previous_maintenance_is_rejected_after_disable_and_re_enable(): void
    {
        $this->homePage();
        $admin = $this->administrator();
        $maintenance = app(MaintenanceMode::class);

        $maintenance->set(true, $admin);
        $firstSecret = $maintenance->bypassSecret();
        $this->assertIsString($firstSecret);

        $cookie = MaintenanceModeBypassCookie::create($firstSecret);

        $maintenance->set(false, $admin);
        $maintenance->set(true, $admin);
        $secondSecret = $maintenance->bypassSecret();
        $this->assertIsString($secondSecret);
        $this->assertNotSame($firstSecret, $secondSecret);

        $this->withCookie($cookie->getName(), $cookie->getValue())
            ->get('/')
            ->assertServiceUnavailable()
            ->assertSee('We\'ll Be Back Soon!', false);
    }

    public function test_bypass_cookie_rejects_wrong_secret(): void
    {
        $this->homePage();
        app(MaintenanceMode::class)->set(true, $this->administrator());

        $cookie = MaintenanceModeBypassCookie::create('wrong-secret-key');

        $this->withCookie($cookie->getName(), $cookie->getValue())
            ->get('/')
            ->assertServiceUnavailable()
            ->assertSee('We\'ll Be Back Soon!', false);
    }

    public function test_disabling_maintenance_queues_forget_bypass_cookie(): void
    {
        $admin = $this->administrator();
        app(MaintenanceMode::class)->set(true, $admin);
        $this->actingAs($admin);

        Livewire::test(MaintenanceModePage::class)
            ->set('data.maintenance_enabled', false)
            ->call('save')
            ->assertNotified('Maintenance mode disabled');

        $response = $this->get('/');
        $forgottenCookie = $response->getCookie('laravel_maintenance');

        $this->assertNotNull($forgottenCookie);
        $this->assertTrue($forgottenCookie->getExpiresTime() <= time());
    }

    public function test_secret_url_does_not_set_cookie_when_maintenance_disabled(): void
    {
        $this->homePage();
        $admin = $this->administrator();
        $maintenance = app(MaintenanceMode::class);

        $maintenance->set(true, $admin);
        $secret = $maintenance->bypassSecret();
        $this->assertIsString($secret);

        $maintenance->set(false, $admin);

        $this->followingRedirects()
            ->get('/'.$secret)
            ->assertCookieMissing('laravel_maintenance')
            ->assertNotFound();
    }

    public function test_stale_bypass_cookie_is_cleared_when_maintenance_is_disabled(): void
    {
        $this->homePage();
        $admin = $this->administrator();
        $maintenance = app(MaintenanceMode::class);

        $maintenance->set(true, $admin);
        $secret = $maintenance->bypassSecret();
        $this->assertIsString($secret);

        $cookie = MaintenanceModeBypassCookie::create($secret);
        $maintenance->set(false, $admin);

        $response = $this->withCookie($cookie->getName(), $cookie->getValue())
            ->get('/')
            ->assertOk();

        $forgottenCookie = $response->getCookie('laravel_maintenance');
        $this->assertNotNull($forgottenCookie);
        $this->assertTrue($forgottenCookie->getExpiresTime() <= time());
    }

    public function test_administrator_login_queues_bypass_cookie_while_maintenance_is_active(): void
    {
        $this->homePage();
        $admin = $this->administrator();
        app(MaintenanceMode::class)->set(true, $admin);

        app(QueueMaintenanceBypassCookieForAdministrator::class)->handle(
            new LoginEvent('web', $admin, false),
        );

        $queuedCookieResponse = $this->get('/');
        $queuedCookieResponse->assertServiceUnavailable();
        $queuedCookieResponse->assertCookie('laravel_maintenance');

        $bypassCookie = $queuedCookieResponse->getCookie('laravel_maintenance');
        $this->assertNotNull($bypassCookie);

        $this->withCookie($bypassCookie->getName(), $bypassCookie->getValue())
            ->get('/')
            ->assertOk()
            ->assertSee('site-ibn-header', false)
            ->assertDontSee('We\'ll Be Back Soon!', false);
    }

    public function test_public_visitors_receive_the_standalone_maintenance_page(): void
    {
        app(MaintenanceMode::class)->set(true, $this->administrator());

        $response = $this->get('/');
        $html = $response->getContent();

        $response->assertServiceUnavailable();
        $response->assertHeader('Retry-After', (string) MaintenanceMode::RETRY_AFTER);
        $response->assertHeader('X-Robots-Tag', 'noindex');
        $this->assertStringContainsString('no-store', (string) $response->headers->get('Cache-Control'));
        $this->assertSame(1, substr_count(strtolower($html), '<html'));
        $response->assertSee('<h1>We\'ll Be Back Soon!</h1>', false);
        $response->assertSee('We\'re performing scheduled maintenance to improve your experience. We apologize for the inconvenience and will be back shortly.', false);
        $response->assertSee('uploads/web-img/ibn-logo.webp', false);
        $response->assertSee('#2e2e80', false);
        $response->assertSee('#4caf50', false);
        $response->assertSee('aria-hidden="true"', false);
        $response->assertDontSee('site-ibn-header', false);
        $response->assertDontSee('site-footer', false);
        $response->assertDontSee('<button', false);
    }

    public function test_administrators_can_browse_the_website_and_admin_panel_during_maintenance(): void
    {
        $this->homePage();
        $admin = $this->administrator();
        app(MaintenanceMode::class)->set(true, $admin);

        $this->actingAs($admin)
            ->get('/')
            ->assertOk()
            ->assertSee('site-ibn-header', false)
            ->assertDontSee('We\'ll Be Back Soon!', false);

        $this->actingAs($admin)
            ->get('/admin')
            ->assertOk();

        $this->actingAs($admin)
            ->get('/admin/maintenance-mode')
            ->assertOk()
            ->assertSee('Enabled');
    }

    public function test_authors_see_the_maintenance_page_but_can_open_the_admin_panel(): void
    {
        $this->homePage();
        app(MaintenanceMode::class)->set(true, $this->administrator());
        $author = User::factory()->create([
            'role' => User::ROLE_AUTHOR,
        ]);

        $this->actingAs($author)
            ->get('/')
            ->assertServiceUnavailable()
            ->assertSee('We\'ll Be Back Soon!', false)
            ->assertDontSee('site-ibn-header', false);

        $this->actingAs($author)
            ->get('/admin')
            ->assertOk();
    }

    public function test_authentication_health_and_api_routes_stay_available(): void
    {
        app(MaintenanceMode::class)->set(true, $this->administrator());

        $this->get('/'.Login::ROUTE_PATH)
            ->assertOk()
            ->assertSee('Control Center', false);

        $this->get(route('filament.admin.auth.password-reset.request'))
            ->assertOk();

        $health = $this->get('/up');
        $health->assertRedirect();
        $this->assertStringEndsWith('/up/', (string) $health->headers->get('Location'));
        $health->assertDontSee('We\'ll Be Back Soon!', false);

        $this->followingRedirects()
            ->get('/up')
            ->assertOk()
            ->assertDontSee('We\'ll Be Back Soon!', false);

        $api = $this->get('/api/example');
        $api->assertRedirect();
        $this->assertStringEndsWith('/api/example/', (string) $api->headers->get('Location'));
        $api->assertDontSee('We\'ll Be Back Soon!', false);

        $this->followingRedirects()
            ->get('/api/example')
            ->assertNotFound()
            ->assertDontSee('We\'ll Be Back Soon!', false);
    }

    public function test_guest_livewire_updates_require_auth_components_not_referer(): void
    {
        app(MaintenanceMode::class)->set(true, $this->administrator());
        $this->startSession();

        $updatePath = EndpointResolver::updatePath();
        $livewireHeaders = [
            'X-Livewire' => 'true',
            'X-CSRF-TOKEN' => csrf_token(),
        ];
        $blockedPayload = ['components' => []];

        $this->withHeaders($livewireHeaders)
            ->postJson($updatePath, $blockedPayload)
            ->assertServiceUnavailable();

        $this->withHeaders($livewireHeaders)
            ->withHeader('Referer', url('/'.Login::ROUTE_PATH))
            ->postJson($updatePath, $blockedPayload)
            ->assertServiceUnavailable();

        $loginComponentName = app('livewire.factory')->resolveComponentName(Login::class);
        $authSnapshot = json_encode([
            'data' => [],
            'memo' => [
                'id' => 'test-login-component',
                'name' => $loginComponentName,
            ],
            'checksum' => 'not-validated-by-maintenance',
        ], JSON_THROW_ON_ERROR);

        $authLivewireResponse = $this->withHeaders($livewireHeaders)
            ->postJson($updatePath, [
                'components' => [
                    [
                        'snapshot' => $authSnapshot,
                        'calls' => [],
                        'updates' => [],
                    ],
                ],
            ]);

        $this->assertNotSame(503, $authLivewireResponse->getStatusCode());
        $authLivewireResponse->assertStatus(419);

        $admin = $this->administrator();

        $this->actingAs($admin)
            ->withHeaders($livewireHeaders)
            ->postJson($updatePath, $blockedPayload)
            ->assertNotFound();
    }

    public function test_disabling_maintenance_restores_the_public_site_on_the_next_request(): void
    {
        $this->homePage();
        $admin = $this->administrator();
        $maintenance = app(MaintenanceMode::class);
        $maintenance->set(true, $admin);

        $this->get('/')->assertServiceUnavailable();

        $maintenance->set(false, $admin);

        $this->get('/')
            ->assertOk()
            ->assertSee('site-ibn-header', false)
            ->assertDontSee('We\'ll Be Back Soon!', false);
    }

    public function test_saving_website_settings_does_not_change_maintenance_mode(): void
    {
        $admin = $this->administrator();
        $this->actingAs($admin);

        $settings = WebsiteSetting::query()->create(
            app(WebsiteSettingService::class)->defaultAttributes()
        );
        $settings->maintenance_enabled = true;
        $settings->maintenance_bypass_secret = 'test-bypass-secret-value';
        $settings->save();

        Livewire::test(WebsiteSettings::class)
            ->set('data.site_name', 'IBN During Maintenance')
            ->call('save')
            ->assertNotified('Website settings saved');

        $settings->refresh();

        $this->assertTrue($settings->maintenance_enabled);
        $this->assertSame('test-bypass-secret-value', $settings->maintenance_bypass_secret);
        $this->assertSame('IBN During Maintenance', $settings->site_name);
        $this->assertTrue(app(MaintenanceMode::class)->enabled());
    }

    private function administrator(): User
    {
        return User::factory()->create([
            'role' => User::ROLE_ADMINISTRATOR,
        ]);
    }

    private function homePage(): void
    {
        Page::query()->create([
            'title' => 'Home',
            'slug' => 'home',
            'template' => 'home',
            'status' => 'published',
            'published_at' => now(),
        ]);
    }
}
