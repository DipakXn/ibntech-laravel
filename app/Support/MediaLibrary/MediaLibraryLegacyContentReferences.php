<?php

namespace App\Support\MediaLibrary;

use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\SoftDeletes;
use Spatie\MediaLibrary\MediaCollections\Models\Media;

class MediaLibraryLegacyContentReferences
{
    /**
     * Editorial content citations via full-table LIKE (pre-index behavior).
     *
     * @return list<array{referencer_type: class-string<Model>, referencer_id: int}>
     */
    public function referencersForLibraryMedia(Media $libraryMedia): array
    {
        $needle = trim((string) $libraryMedia->getPathRelativeToRoot(), '/');

        if ($needle === '') {
            return [];
        }

        $like = '%'.addcslashes($needle, '%_\\').'%';
        $referencers = [];

        foreach (MediaLibraryUsage::contentModels() as $class) {
            $query = $class::query();

            if (in_array(SoftDeletes::class, class_uses_recursive($class), true)) {
                $query->withTrashed();
            }

            foreach ($query->where('content', 'like', $like)->get(['id']) as $record) {
                $referencers[] = [
                    'referencer_type' => $record::class,
                    'referencer_id' => (int) $record->getKey(),
                ];
            }
        }

        return $referencers;
    }
}