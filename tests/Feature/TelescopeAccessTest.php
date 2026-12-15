<?php

namespace Tests\Feature;

use App\Models\User;
use App\Providers\TelescopeServiceProvider;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\Gate;
use Laravel\Telescope\Telescope;
use Tests\TestCase;

class TelescopeAccessTest extends TestCase
{
    use RefreshDatabase;

    protected function setUp(): void
    {
        parent::setUp();

        if ($this->app->getProvider(TelescopeServiceProvider::class) === null) {
            $this->app->register(TelescopeServiceProvider::class);
        }
    }

    public function test_telescope_is_disabled_under_default_testing_configuration(): void
    {
        $this->assertFalse(config('telescope.enabled'));
    }

    public function test_telescope_dashboard_is_not_registered_when_disabled(): void
    {
        $this->get('/telescope')->assertNotFound();
    }

    public function test_view_telescope_gate_allows_administrator(): void
    {
        $admin = User::factory()->create([
            'role' => User::ROLE_ADMINISTRATOR,
            'is_active' => true,
        ]);

        $this->assertTrue(Gate::forUser($admin)->allows('viewTelescope'));
    }

    public function test_view_telescope_gate_denies_author(): void
    {
        $author = User::factory()->create([
            'role' => User::ROLE_AUTHOR,
            'is_active' => true,
        ]);

        $this->assertFalse(Gate::forUser($author)->allows('viewTelescope'));
    }

    public function test_view_telescope_gate_denies_inactive_administrator(): void
    {
        $admin = User::factory()->create([
            'role' => User::ROLE_ADMINISTRATOR,
            'is_active' => false,
        ]);

        $this->assertFalse(Gate::forUser($admin)->allows('viewTelescope'));
    }

    public function test_telescope_check_allows_guest_on_local_environment(): void
    {
        $this->app['env'] = 'local';

        $request = Request::create('/telescope');

        $this->assertTrue(Telescope::check($request));
    }

    public function test_telescope_check_denies_guest_on_non_local_environment(): void
    {
        $this->app['env'] = 'staging';

        $request = Request::create('/telescope');

        $this->assertFalse(Telescope::check($request));
    }

    public function test_telescope_check_denies_author_on_non_local_environment(): void
    {
        $this->app['env'] = 'production';

        $author = User::factory()->create([
            'role' => User::ROLE_AUTHOR,
            'is_active' => true,
        ]);

        $this->actingAs($author);

        $request = Request::create('/telescope');

        $this->assertFalse(Telescope::check($request));
    }

    public function test_telescope_check_allows_administrator_on_non_local_environment(): void
    {
        $this->app['env'] = 'staging';

        $admin = User::factory()->create([
            'role' => User::ROLE_ADMINISTRATOR,
            'is_active' => true,
        ]);

        $this->actingAs($admin);

        $request = Request::create('/telescope');

        $this->assertTrue(Telescope::check($request));
    }
}