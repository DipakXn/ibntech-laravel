<?php

namespace App\Console\Commands;

use App\Models\Article;
use App\Models\Blog;
use App\Models\CaseStudy;
use App\Models\Ebook;
use App\Models\Industry;
use App\Models\LandingPage;
use App\Models\Newsletter;
use App\Models\Page;
use App\Models\PressRelease;
use App\Models\SeoMeta;
use App\Models\WhitePaper;
use App\Support\Seo\ReadingTimeEstimator;
use Illuminate\Console\Command;
use Illuminate\Database\Eloquent\Model;

class BackfillSeoReadingTimeCommand extends Command
{
    protected $signature = 'seo:backfill-reading-time
                            {--dry-run : Report changes without writing (default)}
                            {--apply   : Persist computed reading_time values}';

    protected $description = 'Backfill seo_meta.reading_time for CMS content missing a stored value';

    public function handle(ReadingTimeEstimator $estimator): int
    {
        $apply = (bool) $this->option('apply');

        if (! $apply) {
            $this->warn('Dry run (no database writes). Pass --apply to persist.');
        }

        $updated = 0;
        $skipped = 0;

        foreach ($this->modelClasses() as $class) {
            /** @var class-string<Model> $class */
            $class::query()
                ->with('seoMeta')
                ->orderBy('id')
                ->chunkById(100, function ($models) use ($estimator, $apply, &$updated, &$skipped): void {
                    foreach ($models as $model) {
                        $seoMeta = $model->seoMeta;

                        if (! $seoMeta instanceof SeoMeta) {
                            $skipped++;

                            continue;
                        }

                        if (is_numeric($seoMeta->reading_time) && (int) $seoMeta->reading_time > 0) {
                            $skipped++;

                            continue;
                        }

                        $minutes = $estimator->estimateForModel($model);

                        if ($minutes === null) {
                            $skipped++;

                            continue;
                        }

                        $updated++;

                        if ($apply) {
                            $seoMeta->forceFill(['reading_time' => $minutes])->saveQuietly();
                        }
                    }
                });
        }

        $this->info("Proposed/updated reading_time rows: {$updated}");
        $this->info("Skipped: {$skipped}");

        return self::SUCCESS;
    }

    /**
     * @return list<class-string<Model>>
     */
    private function modelClasses(): array
    {
        return [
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
        ];
    }
}