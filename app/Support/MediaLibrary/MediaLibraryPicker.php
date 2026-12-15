<?php

namespace App\Support\MediaLibrary;

use App\Forms\Components\SpatieMediaLibraryFileUpload;
use Filament\Notifications\Notification;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Http\UploadedFile;
use Illuminate\Validation\ValidationException;
use InvalidArgumentException;
use Livewire\Features\SupportFileUploads\TemporaryUploadedFile;
use Spatie\MediaLibrary\HasMedia;
use Spatie\MediaLibrary\MediaCollections\Models\Media;

class MediaLibraryPicker
{
    public function __construct(private MediaLibraryCopier $copier) {}

    public function attach(SpatieMediaLibraryFileUpload $component, int $mediaId): void
    {
        $record = $this->record($component);

        if (! $record instanceof Model || ! $record instanceof HasMedia || ! $record->exists) {
            Notification::make()
                ->title('Save this record before choosing a library file.')
                ->warning()
                ->send();

            return;
        }

        $source = Media::query()->find($mediaId);

        if (! $source instanceof Media) {
            Notification::make()
                ->title('That library file is no longer available.')
                ->danger()
                ->send();

            return;
        }

        $collection = $component->getCollection() ?? 'default';
        $properties = $component->resolvedCustomProperties();

        if ($collection === 'content_blocks' && blank($properties['block_id'] ?? null)) {
            Notification::make()
                ->title('This image block is missing its id. Add the block again, then choose a file.')
                ->warning()
                ->send();

            return;
        }

        $canonical = $this->canonical($source);
        $existing = $this->existingAttachment($record, $collection, (int) $canonical->getKey(), $properties);

        if ($existing instanceof Media) {
            $this->useAttachment($component, $record, $existing);

            Notification::make()
                ->title('That image is already on this record.')
                ->success()
                ->send();

            return;
        }

        try {
            $copy = $this->copier->copy(
                source: $canonical,
                destination: $record,
                collection: $collection,
                customProperties: $properties,
                acceptedFileTypes: $component->getAcceptedFileTypes(),
                maxKilobytes: $component->getMaxSize(),
            );
        } catch (InvalidArgumentException $exception) {
            Notification::make()
                ->title($exception->getMessage())
                ->danger()
                ->send();

            return;
        }

        $this->useAttachment($component, $record, $copy);

        Notification::make()
            ->title('Copied the file onto this record. The original stays in the library.')
            ->success()
            ->send();
    }

    public function replaceWithUpload(SpatieMediaLibraryFileUpload $component, UploadedFile|TemporaryUploadedFile $file): void
    {
        $record = $this->record($component);

        if (! $record instanceof Model || ! $record instanceof HasMedia || ! $record->exists) {
            Notification::make()
                ->title('Save this record before replacing the image.')
                ->warning()
                ->send();

            return;
        }

        $collection = $component->getCollection() ?? 'default';
        $properties = $component->resolvedCustomProperties();

        if ($collection === 'content_blocks' && blank($properties['block_id'] ?? null)) {
            Notification::make()
                ->title('This image block is missing its id. Add the block again, then replace the file.')
                ->warning()
                ->send();

            return;
        }

        try {
            $attachment = app(MediaLibraryAttacher::class)->fromUpload(
                file: $file,
                record: $record,
                collection: $collection,
                customProperties: $properties,
                acceptedFileTypes: $component->getAcceptedFileTypes(),
                maxKilobytes: $component->getMaxSize(),
            );
        } catch (ValidationException $exception) {
            Notification::make()
                ->title($exception->validator->errors()->first() ?: 'The image could not be uploaded.')
                ->danger()
                ->send();

            return;
        } catch (InvalidArgumentException $exception) {
            Notification::make()
                ->title($exception->getMessage())
                ->danger()
                ->send();

            return;
        }

        $this->useAttachment($component, $record, $attachment);

        Notification::make()
            ->title('Replaced the image. The previous file stays in the Media Library.')
            ->success()
            ->send();
    }

    /**
     * @param  array<string, mixed>  $properties
     */
    private function existingAttachment(Model&HasMedia $record, string $collection, int $canonicalId, array $properties): ?Media
    {
        $query = Media::query()
            ->where('model_type', $record::class)
            ->where('model_id', $record->getKey())
            ->where('collection_name', $collection)
            ->where('custom_properties->'.MediaLibraryUsage::COPIED_FROM, $canonicalId)
            ->orderBy('id');

        if ($collection === 'content_blocks') {
            $query->where('custom_properties->block_id', $properties['block_id'] ?? null);
        }

        $existing = $query->first();

        return $existing instanceof Media ? $existing : null;
    }

    private function canonical(Media $source): Media
    {
        $current = $source;
        $seen = [];

        for ($hop = 0; $hop < 5; $hop++) {
            $seen[(int) $current->getKey()] = true;
            $id = $current->getCustomProperty(MediaLibraryUsage::COPIED_FROM);

            if (! is_numeric($id) || isset($seen[(int) $id])) {
                return $current;
            }

            $next = Media::query()->find((int) $id);

            if (! $next instanceof Media) {
                return $current;
            }

            $current = $next;
        }

        return $current;
    }

    private function useAttachment(SpatieMediaLibraryFileUpload $component, Model $record, Media $attachment): void
    {
        $record->unsetRelation('media');
        $uuid = (string) $attachment->uuid;

        if ($component->isMultiple()) {
            $state = $component->getRawState() ?? [];
            $state[$uuid] = $uuid;
            $component->rawState($state);

            return;
        }

        $component->rawState([$uuid => $uuid]);
    }

    private function record(SpatieMediaLibraryFileUpload $component): mixed
    {
        try {
            return $component->getRecord();
        } catch (\Throwable) {
            return null;
        }
    }
}
