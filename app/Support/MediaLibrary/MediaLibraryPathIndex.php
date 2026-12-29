<?php

namespace App\Support\MediaLibrary;

use App\Models\MediaLibrary;
use Spatie\MediaLibrary\MediaCollections\Models\Media;

class MediaLibraryPathIndex
{
    /**
     * @var array<string, int>|null
     */
    private static ?array $paths = null;

    /**
     * @return array<string, int> relative_path => library media id
     */
    public function paths(): array
    {
        if (self::$paths !== null) {
            return self::$paths;
        }

        self::$paths = [];

        Media::query()
            ->where('model_type', MediaLibrary::class)
            ->orderBy('id')
            ->each(function (Media $media): void {
                $relative = trim((string) $media->getPathRelativeToRoot(), '/');

                if ($relative !== '') {
                    self::$paths[$relative] = (int) $media->getKey();
                }
            });

        return self::$paths;
    }

    /**
     * @return list<int>
     */
    public function libraryMediaIdsInText(string $text): array
    {
        if ($text === '') {
            return [];
        }

        $ids = [];

        foreach ($this->paths() as $relativePath => $mediaId) {
            if (str_contains($text, $relativePath)) {
                $ids[] = $mediaId;
            }
        }

        return array_values(array_unique($ids));
    }

    public static function forget(): void
    {
        self::$paths = null;
    }
}