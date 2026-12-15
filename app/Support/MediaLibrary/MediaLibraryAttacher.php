<?php

namespace App\Support\MediaLibrary;

use Illuminate\Database\Eloquent\Model;
use Illuminate\Http\UploadedFile;
use Livewire\Features\SupportFileUploads\TemporaryUploadedFile;
use Spatie\MediaLibrary\HasMedia;
use Spatie\MediaLibrary\MediaCollections\Models\Media;

class MediaLibraryAttacher
{
    public function __construct(
        private MediaLibraryUploader $uploader,
        private MediaLibraryCopier $copier,
    ) {}

    /**
     * Store a new upload on the library, then attach a new derivative to the record.
     * Existing media rows and files are not read for replacement or deletion here.
     *
     * @param  array<string, mixed>  $customProperties
     * @param  array<int, string>|null  $acceptedFileTypes
     */
    public function fromUpload(
        UploadedFile|TemporaryUploadedFile $file,
        Model&HasMedia $record,
        string $collection,
        array $customProperties = [],
        ?array $acceptedFileTypes = null,
        ?int $maxKilobytes = null,
    ): Media {
        $canonical = $this->uploader->store($file);

        return $this->copier->copy(
            source: $canonical,
            destination: $record,
            collection: $collection,
            customProperties: $customProperties,
            acceptedFileTypes: $acceptedFileTypes,
            maxKilobytes: $maxKilobytes,
        );
    }
}
