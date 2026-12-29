<?php

namespace App\Console\Commands;

use App\Models\MediaLibraryReference;
use App\Models\SeoMeta;
use App\Support\MediaLibrary\MediaLibraryPathIndex;
use App\Support\MediaLibrary\MediaLibraryReferenceSync;
use App\Support\MediaLibrary\MediaLibraryReferencesState;
use App\Support\MediaLibrary\MediaLibraryUsage;
use Illuminate\Console\Command;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\SoftDeletes;
use Spatie\MediaLibrary\MediaCollections\Models\Media;

class BackfillMediaLibraryReferencesCommand extends Command
{
    protected $signature = 'media-library:backfill-references
                            {--apply : Write reference rows to the database}
                            {--json : Output summary as JSON}';

    protected $description = 'Backfill media_library_references from existing copies and content (dry-run by default)';

    public function handle(MediaLibraryReferenceSync $sync): int
    {
        @ini_set('memory_limit', '512M');
        @set_time_limit(0);

        MediaLibraryPathIndex::forget();

        $apply = (bool) $this->option('apply');

        $stats = [
            'mode' => $apply ? 'apply' : 'dry-run',
            'copied_to_source_media_rows' => Media::query()
                ->whereNotNull('custom_properties')
                ->where('custom_properties->'.MediaLibraryUsage::COPIED_FROM, '>', 0)
                ->count(),
            'referenced_in_by_model' => [],
            'reference_rows_after' => null,
        ];

        if ($apply) {
            $sync->syncAllCopiedToFromExistingMedia();

            foreach (MediaLibraryUsage::contentModels() as $class) {
                $stats['referenced_in_by_model'][$class] = $this->backfillContentModel($class, $sync);
            }

            $stats['referenced_in_by_model'][SeoMeta::class] = $this->backfillSeoMeta($sync);

            MediaLibraryReferencesState::markBackfilled();
            $stats['reference_rows_after'] = MediaLibraryReference::query()->count();
            $this->info('Backfill applied. media_library.references_backfilled flag set.');
        } else {
            foreach (MediaLibraryUsage::contentModels() as $class) {
                $stats['referenced_in_by_model'][$class] = $this->countContentModelRecords($class);
            }

            $stats['referenced_in_by_model'][SeoMeta::class] = SeoMeta::query()->count();
            $this->warn('Dry-run only. Pass --apply to write reference rows.');
        }

        if ($this->option('json')) {
            $this->line(json_encode($stats, JSON_PRETTY_PRINT | JSON_UNESCAPED_SLASHES));
        } else {
            $rows = [
                ['mode', $stats['mode']],
                ['copied_to_source_media_rows', (string) $stats['copied_to_source_media_rows']],
            ];

            foreach ($stats['referenced_in_by_model'] as $model => $count) {
                $rows[] = ['records: '.$model, (string) $count];
            }

            if ($stats['reference_rows_after'] !== null) {
                $rows[] = ['reference_rows_after', (string) $stats['reference_rows_after']];
            }

            $this->table(['Metric', 'Value'], $rows);
        }

        return self::SUCCESS;
    }

    /**
     * @param  class-string<Model>  $class
     */
    private function backfillContentModel(string $class, MediaLibraryReferenceSync $sync): int
    {
        $count = 0;
        $query = $class::query();

        if (in_array(SoftDeletes::class, class_uses_recursive($class), true)) {
            $query->withTrashed();
        }

        $query->orderBy('id')->chunkById(50, function ($records) use ($sync, &$count): void {
            foreach ($records as $record) {
                if (method_exists($record, 'getMedia')) {
                    $normalized = $sync->normalizeLibraryMediaIdsInContent($record);

                    if ($normalized !== null) {
                        $record->forceFill(['content' => $normalized])->saveQuietly();
                    }
                }

                $sync->syncReferencedIn($record);
                $count++;
            }
        });

        return $count;
    }

    private function backfillSeoMeta(MediaLibraryReferenceSync $sync): int
    {
        $count = 0;

        SeoMeta::query()->orderBy('id')->chunkById(50, function ($records) use ($sync, &$count): void {
            foreach ($records as $record) {
                $sync->syncReferencedIn($record);
                $count++;
            }
        });

        return $count;
    }

    /**
     * @param  class-string<Model>  $class
     */
    private function countContentModelRecords(string $class): int
    {
        $query = $class::query();

        if (in_array(SoftDeletes::class, class_uses_recursive($class), true)) {
            $query->withTrashed();
        }

        return $query->count();
    }
}