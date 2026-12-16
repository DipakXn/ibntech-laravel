<?php

namespace App\Console\Commands;

use App\Support\Singleton\CookieConsentMetricSingletonResolver;
use App\Support\Singleton\MediaLibrarySingletonResolver;
use App\Support\Singleton\WebsiteSettingSingletonResolver;
use Illuminate\Console\Command;
use InvalidArgumentException;

class AuditSingletonRowsCommand extends Command
{
    protected $signature = 'singleton:audit-rows
                            {target : media_libraries, cookie_consent_metrics, website_settings, or all}
                            {--fix : Merge duplicate rows and delete extras (runs in a transaction)}
                            {--force : Do not ask for confirmation when using --fix}
                            {--json : Output the report as JSON}';

    protected $description = 'Report (or fix) duplicate singleton rows in media library, cookie metrics, or website settings';

    /**
     * @var array<string, class-string>
     */
    private const TARGETS = [
        'media_libraries' => MediaLibrarySingletonResolver::class,
        'cookie_consent_metrics' => CookieConsentMetricSingletonResolver::class,
        'website_settings' => WebsiteSettingSingletonResolver::class,
    ];

    public function handle(): int
    {
        $targets = $this->resolveTargets((string) $this->argument('target'));

        if ($this->option('fix')) {
            return $this->runFix($targets);
        }

        return $this->runAudit($targets);
    }

    /**
     * @return list<string>
     */
    private function resolveTargets(string $target): array
    {
        if ($target === 'all') {
            return array_keys(self::TARGETS);
        }

        if (! isset(self::TARGETS[$target])) {
            throw new InvalidArgumentException(
                "Unknown target [{$target}]. Use media_libraries, cookie_consent_metrics, website_settings, or all.",
            );
        }

        return [$target];
    }

    /**
     * @param  list<string>  $targets
     */
    private function runAudit(array $targets): int
    {
        $hasDuplicates = false;
        $reports = [];

        foreach ($targets as $name) {
            $resolver = app(self::TARGETS[$name]);
            $reports[$name] = $resolver->audit();
            $hasDuplicates = $hasDuplicates || $reports[$name]['has_duplicates'];
        }

        if ($this->option('json')) {
            $this->line(json_encode($reports, JSON_PRETTY_PRINT | JSON_UNESCAPED_SLASHES));

            return $hasDuplicates ? self::FAILURE : self::SUCCESS;
        }

        foreach ($targets as $name) {
            $audit = $reports[$name];
            if ($audit['has_duplicates']) {
                $this->components->warn("{$name}: {$audit['row_count']} row(s) — duplicates present.");
            } else {
                $this->components->info("{$name}: OK ({$audit['row_count']} row(s)).");
            }
        }

        if ($hasDuplicates) {
            $this->newLine();
            $this->line('Run with --fix to merge duplicates. Take a database backup before --fix on production.');

            return self::FAILURE;
        }

        return self::SUCCESS;
    }

    /**
     * @param  list<string>  $targets
     */
    private function runFix(array $targets): int
    {
        $audits = [];

        foreach ($targets as $name) {
            $audits[$name] = app(self::TARGETS[$name])->audit();
        }

        $toFix = array_filter($audits, fn (array $audit): bool => $audit['has_duplicates']);

        if ($toFix === []) {
            $this->components->info('No duplicates to fix.');

            return self::SUCCESS;
        }

        if (! $this->option('force') && ! $this->confirm('Merge duplicate singleton row(s)?', true)) {
            return self::FAILURE;
        }

        $reports = [];

        foreach (array_keys($toFix) as $name) {
            $reports[$name] = app(self::TARGETS[$name])->resolve(dryRun: false);
        }

        if ($this->option('json')) {
            $this->line(json_encode($reports, JSON_PRETTY_PRINT | JSON_UNESCAPED_SLASHES));
        } else {
            foreach ($reports as $name => $report) {
                $this->components->info("{$name}: resolution complete.");
                foreach ($report as $key => $value) {
                    if ($key === 'dry_run') {
                        continue;
                    }
                    $this->components->twoColumnDetail($key, is_scalar($value) ? (string) $value : json_encode($value));
                }
            }
        }

        foreach (array_keys($toFix) as $name) {
            if (app(self::TARGETS[$name])->audit()['has_duplicates']) {
                $this->components->error("{$name} still has duplicates after --fix.");

                return self::FAILURE;
            }
        }

        $this->components->info('All requested targets cleared.');

        return self::SUCCESS;
    }
}
