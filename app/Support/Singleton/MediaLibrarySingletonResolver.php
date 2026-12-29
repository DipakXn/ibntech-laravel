<?php

namespace App\Support\Singleton;

use App\Models\MediaLibrary;
use Illuminate\Support\Facades\DB;
use Spatie\MediaLibrary\MediaCollections\Models\Media;

class MediaLibrarySingletonResolver
{
    /**
     * @return array{row_count: int, has_duplicates: bool}
     */
    public function audit(): array
    {
        $rowCount = (int) DB::table('media_libraries')->count();

        return [
            'row_count' => $rowCount,
            'has_duplicates' => $rowCount > 1,
        ];
    }

    /**
     * @return array{
     *     row_count: int,
     *     rows_deleted: int,
     *     media_reassigned: int,
     *     dry_run: bool,
     * }
     */
    public function resolve(bool $dryRun = false): array
    {
        $report = [
            'row_count' => 0,
            'rows_deleted' => 0,
            'media_reassigned' => 0,
            'dry_run' => $dryRun,
        ];

        $ids = DB::table('media_libraries')->orderBy('id')->pluck('id')->map(fn ($id) => (int) $id);

        $report['row_count'] = $ids->count();

        if ($ids->count() < 2) {
            return $report;
        }

        $canonicalId = $ids->first();
        $duplicateIds = $ids->slice(1)->values()->all();

        $run = function () use ($canonicalId, $duplicateIds, &$report, $dryRun): void {
            if (! $dryRun) {
                $reassigned = Media::query()
                    ->where('model_type', MediaLibrary::class)
                    ->whereIn('model_id', $duplicateIds)
                    ->update(['model_id' => $canonicalId]);

                $report['media_reassigned'] = (int) $reassigned;

                DB::table('media_libraries')->whereIn('id', $duplicateIds)->delete();
            } else {
                $report['media_reassigned'] = (int) Media::query()
                    ->where('model_type', MediaLibrary::class)
                    ->whereIn('model_id', $duplicateIds)
                    ->count();
            }

            $report['rows_deleted'] = count($duplicateIds);
        };

        if ($dryRun) {
            $run();

            return $report;
        }

        DB::transaction($run);

        return $report;
    }
}
