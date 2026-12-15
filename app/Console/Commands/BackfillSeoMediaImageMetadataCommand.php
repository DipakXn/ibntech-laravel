<?php

namespace App\Console\Commands;

use App\Support\Media\MediaImageMetadata;
use Illuminate\Console\Command;
use Spatie\MediaLibrary\MediaCollections\Models\Media;

class BackfillSeoMediaImageMetadataCommand extends Command
{
    protected $signature = 'seo:backfill-media-image-metadata
                            {--dry-run : Report changes without writing (default)}
                            {--apply   : Persist width/height on media custom properties}';

    protected $description = 'Backfill image dimensions on SEO-related Spatie media collections';

    public function handle(MediaImageMetadata $metadata): int
    {
        $apply = (bool) $this->option('apply');

        if (! $apply) {
            $this->warn('Dry run (no database writes). Pass --apply to persist.');
        }

        $updated = 0;
        $skipped = 0;

        Media::query()
            ->whereIn('collection_name', MediaImageMetadata::SEO_COLLECTIONS)
            ->where('mime_type', 'like', 'image/%')
            ->orderBy('id')
            ->chunkById(200, function ($items) use ($metadata, $apply, &$updated, &$skipped): void {
                foreach ($items as $media) {
                    if (! $media instanceof Media) {
                        continue;
                    }

                    $width = data_get($media->custom_properties, MediaImageMetadata::CUSTOM_WIDTH);
                    $height = data_get($media->custom_properties, MediaImageMetadata::CUSTOM_HEIGHT);

                    if (is_numeric($width) && is_numeric($height) && (int) $width > 0 && (int) $height > 0) {
                        $skipped++;

                        continue;
                    }

                    if ($apply) {
                        if ($metadata->syncToMedia($media)) {
                            $updated++;
                        } else {
                            $skipped++;
                        }
                    } else {
                        $fromDisk = $metadata->readFromDisk($media);

                        if ($fromDisk !== []) {
                            $updated++;
                        } else {
                            $skipped++;
                        }
                    }
                }
            });

        $this->info("Rows with dimensions to sync / synced: {$updated}");
        $this->info("Skipped (already set or unreadable): {$skipped}");

        return self::SUCCESS;
    }
}