<?php

namespace App\Console\Commands;

use App\Support\Seo\SeoMetaDuplicateResolver;
use Illuminate\Console\Command;

class AuditSeoMetaDuplicatesCommand extends Command
{
    protected $signature = 'seo-meta:audit-duplicates
                            {--fix : Merge duplicate rows and delete extras (runs in a transaction)}
                            {--force : Do not ask for confirmation when using --fix}
                            {--json : Output the audit report as JSON}';

    protected $description = 'Report (or fix) duplicate seo_meta rows per metable_type + metable_id';

    public function handle(SeoMetaDuplicateResolver $resolver): int
    {
        if ($this->option('fix')) {
            return $this->runFix($resolver);
        }

        return $this->runAudit($resolver);
    }

    private function runAudit(SeoMetaDuplicateResolver $resolver): int
    {
        $report = $resolver->audit();

        if ($this->option('json')) {
            $this->line(json_encode($report, JSON_PRETTY_PRINT | JSON_UNESCAPED_SLASHES));

            return $report['duplicate_groups'] > 0 ? self::FAILURE : self::SUCCESS;
        }

        if ($report['duplicate_groups'] === 0) {
            $this->components->info('No duplicate seo_meta rows found. Safe to apply the unique index migration.');

            return self::SUCCESS;
        }

        $this->components->warn("Found {$report['duplicate_groups']} duplicate metable group(s):");
        foreach ($report['groups'] as $group) {
            $ids = implode(', ', $group['seo_meta_ids']);
            $this->line("  {$group['metable_type']} #{$group['metable_id']} — {$group['count']} rows (ids: {$ids})");
        }

        $this->newLine();
        $this->line('Run with --fix to merge into the highest id per group, then re-run this audit.');
        $this->line('Take a database backup before --fix on production.');

        return self::FAILURE;
    }

    private function runFix(SeoMetaDuplicateResolver $resolver): int
    {
        $audit = $resolver->audit();

        if ($audit['duplicate_groups'] === 0) {
            $this->components->info('No duplicates to fix.');

            return self::SUCCESS;
        }

        if (! $this->option('force') && ! $this->confirm("Merge {$audit['duplicate_groups']} duplicate group(s)?", true)) {
            return self::FAILURE;
        }

        $report = $resolver->resolve(dryRun: false);

        if ($this->option('json')) {
            $this->line(json_encode($report, JSON_PRETTY_PRINT | JSON_UNESCAPED_SLASHES));
        } else {
            $this->components->info('Duplicate resolution complete.');
            $this->components->twoColumnDetail('Groups processed', (string) $report['duplicate_groups']);
            $this->components->twoColumnDetail('Rows deleted', (string) $report['rows_deleted']);
            $this->components->twoColumnDetail('Attributes merged', (string) $report['rows_merged']);
            $this->components->twoColumnDetail('Media reassigned', (string) $report['media_reassigned']);
            $this->components->twoColumnDetail('Media discarded', (string) $report['media_discarded']);
        }

        $remaining = $resolver->audit()['duplicate_groups'];
        if ($remaining > 0) {
            $this->components->error("{$remaining} duplicate group(s) still remain after --fix.");

            return self::FAILURE;
        }

        $this->components->info('All duplicate groups cleared. You can run php artisan migrate for the unique index.');

        return self::SUCCESS;
    }
}