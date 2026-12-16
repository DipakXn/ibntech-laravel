<?php

namespace App\Support\Seo;

use App\Models\MediaLibraryReference;
use App\Models\SeoMeta;
use Illuminate\Support\Collection;
use Illuminate\Support\Facades\DB;
use Spatie\MediaLibrary\MediaCollections\Models\Media;

class SeoMetaDuplicateResolver
{
    /** @var list<string> */
    private const MEDIA_COLLECTIONS = ['og_image', 'twitter_image'];

    /**
     * @return Collection<int, object{metable_type: string, metable_id: int|string, c: int}>
     */
    public function duplicateGroups(): Collection
    {
        return DB::table('seo_meta')
            ->selectRaw('metable_type, metable_id, COUNT(*) as c')
            ->groupBy('metable_type', 'metable_id')
            ->having('c', '>', 1)
            ->orderBy('metable_type')
            ->orderBy('metable_id')
            ->get();
    }

    /**
     * @return array{
     *     duplicate_groups: int,
     *     groups: list<array{metable_type: string, metable_id: int, count: int, seo_meta_ids: list<int>}>
     * }
     */
    public function audit(): array
    {
        $groups = $this->duplicateGroups();

        $details = $groups->map(function (object $row): array {
            $ids = DB::table('seo_meta')
                ->where('metable_type', $row->metable_type)
                ->where('metable_id', $row->metable_id)
                ->orderBy('id')
                ->pluck('id')
                ->map(fn ($id) => (int) $id)
                ->all();

            return [
                'metable_type' => (string) $row->metable_type,
                'metable_id' => (int) $row->metable_id,
                'count' => (int) $row->c,
                'seo_meta_ids' => $ids,
            ];
        })->values()->all();

        return [
            'duplicate_groups' => count($details),
            'groups' => $details,
        ];
    }

    /**
     * @return array{
     *     duplicate_groups: int,
     *     rows_deleted: int,
     *     rows_merged: int,
     *     media_reassigned: int,
     *     media_discarded: int,
     *     references_updated: int,
     *     references_removed: int,
     *     dry_run: bool,
     * }
     */
    public function resolve(bool $dryRun = false): array
    {
        $report = [
            'duplicate_groups' => 0,
            'rows_deleted' => 0,
            'rows_merged' => 0,
            'media_reassigned' => 0,
            'media_discarded' => 0,
            'references_updated' => 0,
            'references_removed' => 0,
            'dry_run' => $dryRun,
        ];

        $groups = $this->duplicateGroups();
        $report['duplicate_groups'] = $groups->count();

        if ($groups->isEmpty()) {
            return $report;
        }

        $run = function () use ($groups, &$report, $dryRun): void {
            foreach ($groups as $group) {
                $this->resolveGroup(
                    (string) $group->metable_type,
                    (int) $group->metable_id,
                    $report,
                    $dryRun,
                );
            }
        };

        if ($dryRun) {
            $run();

            return $report;
        }

        DB::transaction($run);

        return $report;
    }

    /**
     * @param  array{
     *     duplicate_groups: int,
     *     rows_deleted: int,
     *     rows_merged: int,
     *     media_reassigned: int,
     *     media_discarded: int,
     *     references_updated: int,
     *     references_removed: int,
     *     dry_run: bool,
     * }  $report
     */
    private function resolveGroup(string $metableType, int $metableId, array &$report, bool $dryRun): void
    {
        /** @var Collection<int, SeoMeta> $rows */
        $rows = SeoMeta::query()
            ->where('metable_type', $metableType)
            ->where('metable_id', $metableId)
            ->orderBy('id')
            ->get();

        if ($rows->count() < 2) {
            return;
        }

        $keeper = $rows->last();
        $duplicates = $rows->slice(0, -1);

        foreach ($duplicates as $duplicate) {
            $report['rows_merged'] += $this->mergeMissingAttributes($keeper, $duplicate);

            [$reassigned, $discarded] = $this->reconcileMedia($keeper, $duplicate, $dryRun);
            $report['media_reassigned'] += $reassigned;
            $report['media_discarded'] += $discarded;

            [$updated, $removed] = $this->reconcileReferences($keeper, $duplicate, $dryRun);
            $report['references_updated'] += $updated;
            $report['references_removed'] += $removed;

            if (! $dryRun) {
                Media::query()
                    ->where('model_type', SeoMeta::class)
                    ->where('model_id', $duplicate->id)
                    ->delete();

                $duplicate->delete();
            }

            $report['rows_deleted']++;
        }

        if (! $dryRun && $keeper->isDirty()) {
            $keeper->save();
        }
    }

    private function mergeMissingAttributes(SeoMeta $keeper, SeoMeta $duplicate): int
    {
        $merged = 0;

        foreach ($this->mergeableAttributes() as $attribute) {
            if (! $this->isEmptyValue($keeper->getAttribute($attribute))) {
                continue;
            }

            $incoming = $duplicate->getAttribute($attribute);

            if ($this->isEmptyValue($incoming)) {
                continue;
            }

            $keeper->setAttribute($attribute, $incoming);
            $merged++;
        }

        return $merged;
    }

    /**
     * @return list<string>
     */
    private function mergeableAttributes(): array
    {
        return (new SeoMeta)->getFillable();
    }

    private function isEmptyValue(mixed $value): bool
    {
        if ($value === null) {
            return true;
        }

        if (is_string($value)) {
            return trim($value) === '';
        }

        if (is_array($value)) {
            return $value === [];
        }

        return false;
    }

    /**
     * @return array{0: int, 1: int}
     */
    private function reconcileMedia(SeoMeta $keeper, SeoMeta $duplicate, bool $dryRun): array
    {
        $reassigned = 0;
        $discarded = 0;

        foreach (self::MEDIA_COLLECTIONS as $collection) {
            $keeperHas = Media::query()
                ->where('model_type', SeoMeta::class)
                ->where('model_id', $keeper->id)
                ->where('collection_name', $collection)
                ->exists();

            $duplicateMedia = Media::query()
                ->where('model_type', SeoMeta::class)
                ->where('model_id', $duplicate->id)
                ->where('collection_name', $collection)
                ->get();

            foreach ($duplicateMedia as $media) {
                if ($keeperHas) {
                    if (! $dryRun) {
                        $media->delete();
                    }
                    $discarded++;

                    continue;
                }

                if (! $dryRun) {
                    $media->forceFill([
                        'model_id' => $keeper->id,
                    ])->save();
                }

                $reassigned++;
                $keeperHas = true;
            }
        }

        return [$reassigned, $discarded];
    }

    /**
     * @return array{0: int, 1: int}
     */
    private function reconcileReferences(SeoMeta $keeper, SeoMeta $duplicate, bool $dryRun): array
    {
        $updated = 0;
        $removed = 0;

        $references = MediaLibraryReference::query()
            ->where('referencer_type', SeoMeta::class)
            ->where('referencer_id', $duplicate->id)
            ->get();

        foreach ($references as $reference) {
            $conflict = MediaLibraryReference::query()
                ->where('media_id', $reference->media_id)
                ->where('referencer_type', SeoMeta::class)
                ->where('referencer_id', $keeper->id)
                ->where('kind', $reference->kind)
                ->exists();

            if ($conflict) {
                if (! $dryRun) {
                    $reference->delete();
                }
                $removed++;

                continue;
            }

            if (! $dryRun) {
                $reference->forceFill(['referencer_id' => $keeper->id])->save();
            }

            $updated++;
        }

        return [$updated, $removed];
    }
}