<?php

namespace App\Observers;

use App\Support\MediaLibrary\MediaLibraryReferenceSync;
use Illuminate\Database\Eloquent\Model;

class MediaLibraryReferenceModelObserver
{
    public function deleted(Model $model): void
    {
        app(MediaLibraryReferenceSync::class)->purgeReferencer($model);
    }

    public function forceDeleted(Model $model): void
    {
        app(MediaLibraryReferenceSync::class)->purgeReferencer($model);
    }
}