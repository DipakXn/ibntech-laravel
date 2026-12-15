<?php

namespace App\Support\MediaLibrary;

use App\Models\MediaLibrary;
use RuntimeException;
use Spatie\MediaLibrary\MediaCollections\Models\Media;

/**
 * Keeps an existing content file when an editor removes it from a record.
 *
 * The media row is reassigned to the library with the same id, file name, disk,
 * collection, and directory. The file is not copied, renamed, moved, or deleted.
 * saveQuietly() skips Spatie path sync so a model change cannot relocate bytes.
 */
class MediaLibraryRetention
{
    public const PRESERVED_DIRECTORY = 'preserved_directory';

    /**
     * Tracks the model instance already kept during this request.
     * A later test or a freshly loaded row is a different instance, so an
     * explicit library delete still works.
     */
    private static ?\WeakMap $kept = null;

    public function keep(Media $media): bool
    {
        $kept = self::$kept ??= new \WeakMap();

        if (isset($kept[$media])) {
            return true;
        }

        $id = (int) $media->getKey();

        if ($media->model_type === MediaLibrary::class || ! $media->exists || $id <= 0) {
            return false;
        }

        $directory = $this->currentDirectory($media);

        if ($directory === '') {
            throw new RuntimeException('This image could not be kept in the Media Library because its storage path could not be resolved. It was not deleted.');
        }

        $kept[$media] = true;

        app(MediaLibraryReferenceSync::class)->removeCopiedToFromMedia($media);

        $library = MediaLibrary::singleton();
        $media->setCustomProperty(self::PRESERVED_DIRECTORY, $directory);
        $media->forceFill([
            'model_type' => $library::class,
            'model_id' => $library->getKey(),
        ]);
        $media->saveQuietly();
        $media->unsetRelation('model');

        MediaLibraryPathIndex::forget();

        return true;
    }

    private function currentDirectory(Media $media): string
    {
        $relative = trim(str_replace('\\', '/', $media->getPathRelativeToRoot()), '/');
        $directory = trim(str_replace('\\', '/', dirname($relative)), '/');

        if ($directory === '' || $directory === '.' || $directory === '/') {
            return '';
        }

        return $directory;
    }
}
