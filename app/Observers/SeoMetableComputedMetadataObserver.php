<?php

namespace App\Observers;

use App\Models\SeoMeta;
use App\Support\Seo\ReadingTimeEstimator;
use Illuminate\Database\Eloquent\Model;

class SeoMetableComputedMetadataObserver
{
    /**
     * Model attributes that drive reading-time estimates when changed.
     *
     * @var list<string>
     */
    private const CONTENT_ATTRIBUTES = [
        'content',
        'excerpt',
        'summary',
        'template',
    ];

    public function __construct(
        protected ReadingTimeEstimator $readingTimeEstimator,
    ) {}

    public function saved(Model $model): void
    {
        if (! method_exists($model, 'seoMeta')) {
            return;
        }

        $model->unsetRelation('seoMeta');
        $seoMeta = $model->seoMeta()->first();

        if (! $seoMeta instanceof SeoMeta) {
            return;
        }

        if (! $this->shouldRefreshReadingTime($model, $seoMeta)) {
            return;
        }

        $minutes = $this->readingTimeEstimator->estimateForModel($model);

        if ($minutes === null) {
            return;
        }

        if ((int) $seoMeta->reading_time === $minutes) {
            return;
        }

        // Manual reading_time in Filament is kept until body/template fields change (see shouldRefreshReadingTime).
        $seoMeta->forceFill(['reading_time' => $minutes])->saveQuietly();
    }

    private function shouldRefreshReadingTime(Model $model, SeoMeta $seoMeta): bool
    {
        if (! $this->positiveInt($seoMeta->reading_time)) {
            return true;
        }

        foreach (self::CONTENT_ATTRIBUTES as $attribute) {
            if ($model->wasChanged($attribute)) {
                return true;
            }
        }

        return false;
    }

    private function positiveInt(mixed $value): bool
    {
        if (! is_numeric($value)) {
            return false;
        }

        return (int) $value > 0;
    }
}