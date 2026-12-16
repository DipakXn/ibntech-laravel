<?php

namespace App\Support\Singleton;

use App\Models\WebsiteSetting;
use Illuminate\Support\Collection;
use Illuminate\Support\Facades\DB;
use Spatie\MediaLibrary\MediaCollections\Models\Media;

class WebsiteSettingSingletonResolver
{
    /** @var list<string> */
    private const MEDIA_COLLECTIONS = [
        'site_logo',
        'site_logo_dark',
        'favicon',
        'apple_touch_icon',
        'default_og_image',
    ];

    /**
     * @return array{row_count: int, has_duplicates: bool}
     */
    public function audit(): array
    {
        $rowCount = (int) DB::table('website_settings')->count();

        return [
            'row_count' => $rowCount,
            'has_duplicates' => $rowCount > 1,
        ];
    }

    /**
     * @return array{
     *     row_count: int,
     *     rows_deleted: int,
     *     attributes_merged: int,
     *     media_reassigned: int,
     *     media_discarded: int,
     *     dry_run: bool,
     * }
     */
    public function resolve(bool $dryRun = false): array
    {
        $report = [
            'row_count' => 0,
            'rows_deleted' => 0,
            'attributes_merged' => 0,
            'media_reassigned' => 0,
            'media_discarded' => 0,
            'dry_run' => $dryRun,
        ];

        /** @var Collection<int, WebsiteSetting> $rows */
        $rows = WebsiteSetting::query()
            ->orderByDesc('updated_at')
            ->orderBy('id')
            ->get();

        $report['row_count'] = $rows->count();

        if ($rows->count() < 2) {
            return $report;
        }

        $keeper = $rows->first();
        $duplicates = $rows->slice(1);

        $run = function () use ($keeper, $duplicates, &$report, $dryRun): void {
            foreach ($duplicates as $duplicate) {
                $report['attributes_merged'] += $this->mergeMissingAttributes($keeper, $duplicate);

                [$reassigned, $discarded] = $this->reconcileMedia($keeper, $duplicate, $dryRun);
                $report['media_reassigned'] += $reassigned;
                $report['media_discarded'] += $discarded;

                if (! $dryRun) {
                    $duplicate->delete();
                }

                $report['rows_deleted']++;
            }

            if (! $dryRun && $keeper->isDirty()) {
                $keeper->save();
            }
        };

        if ($dryRun) {
            $run();

            return $report;
        }

        DB::transaction($run);

        return $report;
    }

    private function mergeMissingAttributes(WebsiteSetting $keeper, WebsiteSetting $duplicate): int
    {
        $merged = 0;

        foreach ((new WebsiteSetting)->getFillable() as $attribute) {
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
    private function reconcileMedia(WebsiteSetting $keeper, WebsiteSetting $duplicate, bool $dryRun): array
    {
        $reassigned = 0;
        $discarded = 0;

        foreach (self::MEDIA_COLLECTIONS as $collection) {
            $keeperHas = Media::query()
                ->where('model_type', WebsiteSetting::class)
                ->where('model_id', $keeper->id)
                ->where('collection_name', $collection)
                ->exists();

            $duplicateMedia = Media::query()
                ->where('model_type', WebsiteSetting::class)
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
}
