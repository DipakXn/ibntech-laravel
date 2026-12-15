<?php

namespace App\Filament\Actions;

use App\Forms\Components\SpatieMediaLibraryFileUpload;
use App\Rules\ValidMediaLibraryUpload;
use App\Support\MediaLibrary\MediaLibraryPicker;
use Filament\Actions\Action;
use Filament\Forms\Components\FileUpload;
use Filament\Notifications\Notification;
use Filament\Support\Enums\Width;
use Filament\Support\Icons\Heroicon;
use Illuminate\Http\UploadedFile;
use Livewire\Features\SupportFileUploads\TemporaryUploadedFile;

class ReplaceImageAction
{
    public static function make(): Action
    {
        return Action::make('replaceImage')
            ->label('Replace image')
            ->icon(Heroicon::OutlinedArrowPath)
            ->color('gray')
            ->modalHeading('Replace image')
            ->modalWidth(Width::FiveExtraLarge)
            ->modalSubmitActionLabel('Replace image')
            ->visible(fn (SpatieMediaLibraryFileUpload $component): bool => self::hasImagePreview($component))
            ->schema(function (SpatieMediaLibraryFileUpload $component): array {
                return [
                    FileUpload::make('replacement')
                        ->label('Upload a new image')
                        ->helperText('The image already on this record stays in the Media Library. You can also select an existing library image below.')
                        ->storeFiles(false)
                        ->image()
                        ->acceptedFileTypes($component->getAcceptedFileTypes())
                        ->maxSize($component->getMaxSize())
                        ->rules([new ValidMediaLibraryUpload])
                        ->columnSpanFull(),
                    ...ChooseFromLibraryAction::pickerFields($component, required: false),
                ];
            })
            ->action(function (SpatieMediaLibraryFileUpload $component, array $data, MediaLibraryPicker $picker): void {
                $upload = self::uploadedFile($data['replacement'] ?? null);
                $mediaId = (int) ($data['media_id'] ?? 0);

                if ($upload instanceof UploadedFile || $upload instanceof TemporaryUploadedFile) {
                    $picker->replaceWithUpload($component, $upload);

                    return;
                }

                if ($mediaId > 0) {
                    $picker->attach($component, $mediaId);

                    return;
                }

                Notification::make()
                    ->title('Upload a new image or select one from the library.')
                    ->warning()
                    ->send();
            });
    }

    public static function hasImagePreview(SpatieMediaLibraryFileUpload $component): bool
    {
        if ($component->getCollection() === 'library') {
            return false;
        }

        $types = $component->getAcceptedFileTypes() ?? [];
        $acceptsImages = collect($types)->contains(
            fn (mixed $type): bool => $type === 'image/*' || (is_string($type) && str_starts_with($type, 'image/')),
        );

        if (! $acceptsImages) {
            return false;
        }

        return filled($component->getRawState());
    }

    private static function uploadedFile(mixed $file): UploadedFile|TemporaryUploadedFile|null
    {
        if (is_array($file)) {
            $file = reset($file);
        }

        if ($file instanceof UploadedFile || $file instanceof TemporaryUploadedFile) {
            return $file;
        }

        return null;
    }
}
