<?php

namespace App\Observers;

use App\Support\Media\MediaImageMetadata;
use App\Support\MediaLibrary\MediaLibraryPathIndex;
use App\Support\MediaLibrary\MediaLibraryReferenceSync;
use App\Support\MediaLibrary\MediaLibraryRetention;
use Spatie\MediaLibrary\MediaCollections\Models\Media;

class MediaLibraryReferenceMediaObserver
{
    public function deleting(Media $media): ?bool
    {
        if (app(MediaLibraryRetention::class)->keep($media)) {
            return false;
        }

        return null;
    }

    public function saved(Media $media): void
    {
        app(MediaLibraryReferenceSync::class)->syncCopiedToFromMedia($media);
        app(MediaImageMetadata::class)->syncToMedia($media);
    }

    public function deleted(Media $media): void
    {
        app(MediaLibraryReferenceSync::class)->removeCopiedToFromMedia($media);
        MediaLibraryPathIndex::forget();
    }

    public function created(Media $media): void
    {
        if ($media->model_type === \App\Models\MediaLibrary::class) {
            MediaLibraryPathIndex::forget();
        }
    }
}