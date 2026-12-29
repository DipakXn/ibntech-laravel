<?php

namespace App\Console\Commands;

use App\Models\User;
use App\Support\Users\AdministratorAccessAudit;
use Illuminate\Console\Command;

class PromoteLegacyAdministratorsCommand extends Command
{
    protected $signature = 'cms:promote-legacy-administrators
                            {--execute : Persist role=administrator for legacy-only accounts (default is dry-run)}';

    protected $description = 'Promote active users who are administrators only via CMS_LEGACY_SUPER_ADMIN_EMAILS';

    public function handle(AdministratorAccessAudit $audit): int
    {
        $candidates = $audit->legacyOnlyAdministrators();

        if ($candidates->isEmpty()) {
            $this->components->info('No legacy-only administrators found. Nothing to promote.');

            return self::SUCCESS;
        }

        $this->components->warn($candidates->count().' account(s) have administrator access via legacy email only:');
        foreach ($candidates as $user) {
            $this->line("  [{$user->getKey()}] {$user->email} (stored role: {$user->role})");
        }

        if (! $this->option('execute')) {
            $this->newLine();
            $this->line('Dry run only. Re-run with --execute to set role=administrator on these accounts.');

            return self::SUCCESS;
        }

        if ($this->input->isInteractive() && ! $this->confirm('Promote the accounts listed above to role=administrator?', false)) {
            $this->components->warn('No changes were made.');

            return self::SUCCESS;
        }

        $promoted = 0;

        foreach ($candidates as $user) {
            $user->skipAccessGuard = true;
            $user->role = User::ROLE_ADMINISTRATOR;
            $user->save();
            $promoted++;
            $this->line("Promoted [{$user->getKey()}] {$user->email}");
        }

        $this->components->info("Promoted {$promoted} account(s). Clear CMS_LEGACY_SUPER_ADMIN_EMAILS when ready, then run php artisan config:cache and cms:audit-administrators.");

        return self::SUCCESS;
    }
}