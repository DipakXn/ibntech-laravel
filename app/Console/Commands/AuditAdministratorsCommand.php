<?php

namespace App\Console\Commands;

use App\Support\Users\AdministratorAccessAudit;
use Illuminate\Console\Command;

class AuditAdministratorsCommand extends Command
{
    protected $signature = 'cms:audit-administrators
                            {--json : Output the report as JSON}
                            {--strict : Exit with failure when critical configuration issues exist}';

    protected $description = 'Report administrator roles, legacy email bypasses, and configuration risks (read-only)';

    public function handle(AdministratorAccessAudit $audit): int
    {
        $report = $audit->report();

        if ($this->option('json')) {
            $this->line(json_encode($report, JSON_PRETTY_PRINT | JSON_UNESCAPED_SLASHES));

            return $this->exitCode($audit);
        }

        $this->components->twoColumnDetail('Application environment', $report['app_environment']);

        $legacy = $report['legacy_emails'];
        $this->components->twoColumnDetail(
            'Legacy administrator emails',
            $legacy === [] ? '(none)' : implode(', ', $legacy),
        );

        $this->newLine();
        $this->components->info('Users with role = administrator');
        if ($report['role_administrators'] === []) {
            $this->line('  (none)');
        } else {
            foreach ($report['role_administrators'] as $user) {
                $active = $user['is_active'] ? 'active' : 'inactive';
                $this->line("  [{$user['id']}] {$user['email']} ({$active})");
            }
        }

        $this->newLine();
        $this->components->info('Legacy-only administrators (role column is not administrator)');
        if ($report['legacy_only_administrators'] === []) {
            $this->line('  (none)');
        } else {
            foreach ($report['legacy_only_administrators'] as $user) {
                $this->line("  [{$user['id']}] {$user['email']} (stored role: {$user['role']})");
            }
        }

        $this->newLine();
        $this->components->info('Configuration notes');
        if ($report['configuration_issues'] === []) {
            $this->line('  No issues detected.');
        } else {
            foreach ($report['configuration_issues'] as $issue) {
                $tag = strtoupper($issue['severity']);
                $this->line("  [{$tag}] {$issue['message']}");
            }
        }

        $this->newLine();
        $this->line('Production: set CMS_LEGACY_SUPER_ADMIN_EMAILS= (empty), run php artisan config:cache, then re-run this audit.');
        $this->line('Before clearing legacy emails, promote legacy-only users: php artisan cms:promote-legacy-administrators --execute');

        return $this->exitCode($audit);
    }

    private function exitCode(AdministratorAccessAudit $audit): int
    {
        if ($this->option('strict') && $audit->hasBlockingConfigurationIssues()) {
            return self::FAILURE;
        }

        return self::SUCCESS;
    }
}