<?php

namespace App\Console\Commands;

use App\Models\Blog;
use App\Support\BlockContent;
use Illuminate\Console\Command;

class BackfillBlogSearchPlainCommand extends Command
{
    protected $signature = 'blogs:backfill-search-plain
                            {--dry-run : Report counts without writing}';

    protected $description = 'Populate blogs.search_plain from block content for existing records';

    public function handle(): int
    {
        $dryRun = (bool) $this->option('dry-run');

        if ($dryRun) {
            $this->warn('Dry run — no database writes.');
        }

        $updated = 0;
        $skipped = 0;

        Blog::query()
            ->orderBy('id')
            ->lazyById(100)
            ->each(function (Blog $blog) use ($dryRun, &$updated, &$skipped): void {
                $plain = BlockContent::toPlainText($blog->content);

                if ($blog->search_plain === $plain) {
                    $skipped++;

                    return;
                }

                if ($dryRun) {
                    $updated++;

                    return;
                }

                $blog->search_plain = $plain;
                $blog->saveQuietly();
                $updated++;
            });

        $this->info("Updated: {$updated}, unchanged: {$skipped}.");

        return self::SUCCESS;
    }
}