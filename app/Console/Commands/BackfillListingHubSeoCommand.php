<?php

namespace App\Console\Commands;

use App\Services\ListingHubSeoBackfillService;
use Illuminate\Console\Command;

/**
 * Create missing listing-hub Pages and fill empty listing SEO fields.
 *
 * Safety contract:
 *  - Fail-closed: dry-run by default unless --apply is explicitly passed.
 *  - Identifies hubs by slug, never by page id.
 *  - Creates blog and case-study hub Pages only when those slugs are absent.
 *  - Fills only empty SEO fields and never overwrites a non-empty value.
 *  - Does not change status, title, or template on existing hub Pages.
 *  - Does not scaffold Blade or CSS files.
 */
class BackfillListingHubSeoCommand extends Command
{
    protected $signature = 'pages:backfill-listing-hub-seo
                            {--dry-run : Perform a dry run audit without database changes (default)}
                            {--apply   : Apply the proposed listing hub SEO updates to the database}';

    protected $description = 'Create missing listing hub Pages and fill empty listing SEO (dry-run by default; use --apply to write)';

    public function handle(ListingHubSeoBackfillService $service): int
    {
        $isApply = (bool) $this->option('apply');
        $report = $service->audit();

        $this->newLine();
        $this->line('pages:backfill-listing-hub-seo');
        $this->line('Mode: '.($isApply ? 'APPLY' : 'DRY RUN'));
        $this->newLine();

        $rows = [];

        foreach ($report['hubs'] as $hub) {
            $rows[] = [
                $hub['slug'],
                $hub['exists'] ? (string) $hub['page_id'] : 'missing',
                $hub['status'] ?? '—',
                $hub['create_page'] ? 'yes' : 'no',
                $hub['missing_fields'] === [] ? '—' : implode(', ', $hub['missing_fields']),
            ];
        }

        $this->table(
            ['Slug', 'Page ID', 'Status', 'Create Page', 'Empty SEO fields'],
            $rows
        );

        $this->info('Pages to create: '.$report['created_pages']);
        $this->info('Empty SEO fields to fill: '.$report['filled_fields']);

        if (! $isApply) {
            $this->warn('DRY RUN COMPLETE — Zero database changes were made.');
            $this->warn('Run with --apply once explicitly approved.');

            return self::SUCCESS;
        }

        $result = $service->apply($report);

        $this->info("Applied: {$result['created']} pages created, {$result['updated']} hub SEO records updated.");

        return self::SUCCESS;
    }
}
