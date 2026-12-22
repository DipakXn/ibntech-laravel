<?php

namespace App\Filament\Resources\Pages\Schemas;

use App\Filament\Schemas\ContentTemplateForm;
use App\Filament\Schemas\SeoMetaSchema;
use App\Forms\Components\SpatieMediaLibraryFileUpload;
use App\Models\Page;
use App\Support\ContentTemplates\ContentTemplateKind;
use App\Support\ListingHubs\ListingHub;
use Filament\Forms\Components\DateTimePicker;
use Filament\Forms\Components\Select;
use Filament\Forms\Components\TextInput;
use Filament\Schemas\Components\Callout;
use Filament\Schemas\Components\Section;
use Filament\Schemas\Schema;
use Filament\Support\Icons\Heroicon;

class PageForm
{
    public static function configure(Schema $schema): Schema
    {
        return $schema
            ->columns([
                'lg' => 3,
            ])
            ->components([
                Callout::make('Listing SEO')
                    ->description(fn (?Page $record): string => self::listingHubNote($record))
                    ->icon(Heroicon::OutlinedInformationCircle)
                    ->color('info')
                    ->visible(fn (?Page $record): bool => ListingHub::isHubPage($record))
                    ->columnSpanFull(),
                Callout::make('Draft listing SEO')
                    ->description(fn (?Page $record): string => self::listingHubDraftNotice($record))
                    ->icon(Heroicon::OutlinedExclamationTriangle)
                    ->color('warning')
                    ->visible(fn (?Page $record): bool => ListingHub::isHubPage($record) && $record?->status !== 'published')
                    ->columnSpanFull(),
                Section::make('Page details')
                    ->description(fn (?Page $record): string => ListingHub::isHubPage($record)
                        ? 'This record stores SEO for a public listing URL. The listing layout stays in the module template.'
                        : 'Organize the page URL, template, and publishing state.')
                    ->schema([
                        TextInput::make('title')
                            ->required()
                            ->maxLength(255),
                        ContentTemplateForm::slug(ContentTemplateKind::Page),
                        ContentTemplateForm::template()
                            ->visible(fn (?Page $record): bool => ! ListingHub::isHubPage($record)),
                        ...ContentTemplateForm::assetPlaceholders(ContentTemplateKind::Page),
                    ])
                    ->columns(2)
                    ->columnSpan([
                        'lg' => 2,
                    ]),
                Section::make('Publishing')
                    ->description(fn (?Page $record): string => ListingHub::isHubPage($record)
                        ? 'Publish this record to use its SEO on the live listing. The listing itself stays online while this record is a draft.'
                        : 'Control visibility and the featured image used for previews and social sharing.')
                    ->schema([
                        Select::make('status')
                            ->options([
                                'draft' => 'Draft',
                                'published' => 'Published',
                            ])
                            ->default('draft')
                            ->required()
                            ->live()
                            ->rules([
                                ContentTemplateForm::publishRule(ContentTemplateKind::Page),
                            ]),
                        DateTimePicker::make('published_at')
                            ->label('Published Date')
                            ->seconds(false)
                            ->helperText('Public display and listing date. Leave empty for drafts. Laravel created_at is not changed.'),
                        SpatieMediaLibraryFileUpload::make('featured_image')
                            ->label('Featured Image')
                            ->collection('featured_image')
                            ->visibility('public')
                            ->image()
                            ->imageEditor()
                            ->imagePreviewHeight('180')
                            ->maxSize(4096)
                            ->helperText(ContentTemplateForm::FEATURED_IMAGE_HELP),
                    ])
                    ->columnSpan(1),
                SeoMetaSchema::make(pageSitemapOverrides: true),
            ]);
    }

    private static function listingHubNote(?Page $record): string
    {
        $url = ListingHub::publicUrl((string) $record?->slug) ?? '/'.$record?->slug.'/';

        return 'This Page controls SEO for '.$url.'. The listing layout and item list stay in the module template.';
    }

    private static function listingHubDraftNotice(?Page $record): string
    {
        $url = ListingHub::publicUrl((string) $record?->slug) ?? '/'.$record?->slug.'/';

        return 'This listing SEO record is a draft. '.$url.' is live, but it still uses the built-in SEO until you publish this Page.';
    }
}
