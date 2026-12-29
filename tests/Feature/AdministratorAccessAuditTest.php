<?php

namespace Tests\Feature;

use App\Models\User;
use App\Support\Users\AdministratorAccessAudit;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Tests\TestCase;

class AdministratorAccessAuditTest extends TestCase
{
    use RefreshDatabase;

    protected function setUp(): void
    {
        parent::setUp();

        config(['cms.legacy_super_admin_emails' => []]);
    }

    public function test_audit_command_lists_role_and_legacy_only_administrators(): void
    {
        User::factory()->create([
            'email' => 'role-admin@example.com',
            'role' => User::ROLE_ADMINISTRATOR,
            'is_active' => true,
        ]);

        User::factory()->create([
            'email' => 'legacy-only-user@example.com',
            'role' => User::ROLE_AUTHOR,
            'is_active' => true,
        ]);

        config(['cms.legacy_super_admin_emails' => ['legacy-only-user@example.com']]);

        $report = app(AdministratorAccessAudit::class)->report();

        $this->assertCount(1, $report['role_administrators']);
        $this->assertSame('role-admin@example.com', $report['role_administrators'][0]['email']);
        $this->assertCount(1, $report['legacy_only_administrators']);
        $this->assertSame('legacy-only-user@example.com', $report['legacy_only_administrators'][0]['email']);

        $this->artisan('cms:audit-administrators')
            ->expectsOutputToContain('role-admin@example.com')
            ->expectsOutputToContain('legacy-only-user@example.com')
            ->assertSuccessful();
    }

    public function test_strict_audit_fails_when_production_has_legacy_emails(): void
    {
        $this->app['env'] = 'production';

        config(['cms.legacy_super_admin_emails' => ['ops@example.com']]);

        $this->artisan('cms:audit-administrators', ['--strict' => true])
            ->assertFailed();
    }

    public function test_promote_command_dry_run_does_not_change_roles(): void
    {
        $user = User::factory()->create([
            'email' => 'promote-me@example.com',
            'role' => User::ROLE_AUTHOR,
            'is_active' => true,
        ]);

        config(['cms.legacy_super_admin_emails' => ['promote-me@example.com']]);

        $this->artisan('cms:promote-legacy-administrators')
            ->expectsOutputToContain('Dry run only')
            ->assertSuccessful();

        $this->assertSame(User::ROLE_AUTHOR, $user->fresh()->role);
    }

    public function test_promote_command_execute_sets_administrator_role(): void
    {
        $user = User::factory()->create([
            'email' => 'promote-me@example.com',
            'role' => User::ROLE_AUTHOR,
            'is_active' => true,
        ]);

        config(['cms.legacy_super_admin_emails' => ['promote-me@example.com']]);

        $this->artisan('cms:promote-legacy-administrators', ['--execute' => true, '--no-interaction' => true])
            ->assertSuccessful();

        $this->assertSame(User::ROLE_ADMINISTRATOR, $user->fresh()->role);
        $this->assertTrue($user->fresh()->isAdministrator());
    }

    public function test_configuration_issue_when_legacy_only_administrators_exist(): void
    {
        User::factory()->create([
            'email' => 'legacy-only@example.com',
            'role' => User::ROLE_AUTHOR,
            'is_active' => true,
        ]);

        config(['cms.legacy_super_admin_emails' => ['legacy-only@example.com']]);

        $issues = app(AdministratorAccessAudit::class)->configurationIssues();

        $this->assertNotEmpty($issues);
        $this->assertStringContainsString('legacy email only', $issues[0]['message']);
    }
}