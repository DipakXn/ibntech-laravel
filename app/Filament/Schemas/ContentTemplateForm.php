<?php

namespace App\Filament\Schemas;

use App\Models\Page;
use App\Rules\ContentTemplateSlug;
use App\Rules\PublishedTemplateAssetsExist;
use App\Services\ContentTemplateScaffold;
use App\Support\ContentTemplates\ContentTemplateKind;
use App\Support\ListingHubs\ListingHub;
use Filament\Forms\Components\Placeholder;
use Filament\Forms\Components\TextInput;
use Filament\Schemas\Components\Utilities\Get;
use Filament\Schemas\Components\Utilities\Set;
use Illuminate\Database\Eloquent\Model;

class ContentTemplateForm
{
    public const FEATURED_IMAGE_HELP = 'Used for SEO, social sharing, and listings. The in-page hero is defined in the Blade file, not by this image.';

    public static function slug(ContentTemplateKind $kind): TextInput
    {
        return TextInput::make('slug')
            ->required()
            ->maxLength(ContentTemplateScaffold::MAX_SLUG_LENGTH)
            ->live(onBlur: true)
            ->unique(ignoreRecord: true)
            ->rules([
                fn (?Model $record): ContentTemplateSlug => new ContentTemplateSlug(
                    $kind,
                    $record instanceof Model ? (string) $record->getAttribute('slug') : null,
                ),
            ])
            ->readOnly(fn (?Model $record): bool => $kind === ContentTemplateKind::Page
                && $record instanceof Page
                && ListingHub::contains((string) $record->slug))
            ->dehydrated()
            ->afterStateUpdated(function (?string $state, Set $set, string $operation): void {
                if ($operation === 'create') {
                    $set('template', (string) $state);
                }
            })
            ->helperText(fn (?Model $record): string => $kind === ContentTemplateKind::Page
                && $record instanceof Page
                && ListingHub::contains((string) $record->slug)
                    ? 'This slug is locked because it is the public listing URL.'
                    : 'Lowercase letters, numbers, and hyphens. This becomes the public URL. The Blade and CSS filenames stay on the template name chosen at creation.');
    }

    public static function template(): TextInput
    {
        return TextInput::make('template')
            ->label('Template')
            ->readOnly()
            ->dehydrated()
            ->helperText('Set from the slug when the record is created. Later slug changes do not rename the Blade or CSS file.');
    }

    /**
     * @return list<Placeholder>
     */
    public static function assetPlaceholders(ContentTemplateKind $kind): array
    {
        $scaffold = app(ContentTemplateScaffold::class);

        return [
            Placeholder::make('blade_availability')
                ->label('Blade file')
                ->content(fn (Get $get): string => $scaffold->availabilityLabel(
                    $scaffold->bladeExists($kind, (string) $get('template')),
                ))
                ->visible(fn (string $operation, ?Model $record): bool => $operation === 'edit' && ! self::isListingHubRecord($kind, $record)),
            Placeholder::make('css_availability')
                ->label('CSS file')
                ->content(fn (Get $get): string => $scaffold->availabilityLabel(
                    $scaffold->cssExists($kind, (string) $get('template')),
                ))
                ->visible(fn (string $operation, ?Model $record): bool => $operation === 'edit' && ! self::isListingHubRecord($kind, $record)),
        ];
    }

    public static function publishRule(ContentTemplateKind $kind): \Closure
    {
        return fn (Get $get, string $operation, ?Model $record): PublishedTemplateAssetsExist => new PublishedTemplateAssetsExist(
            $kind,
            (string) ($get('template') ?: ''),
            $operation === 'edit' && ! self::isListingHubRecord($kind, $record),
        );
    }

    public static function isListingHubRecord(ContentTemplateKind $kind, mixed $record): bool
    {
        return $kind === ContentTemplateKind::Page
            && $record instanceof Page
            && ListingHub::contains((string) $record->slug);
    }
}
