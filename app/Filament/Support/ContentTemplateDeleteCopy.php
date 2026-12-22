<?php

namespace App\Filament\Support;

use App\Filament\Resources\Industries\IndustryResource;
use App\Filament\Resources\LandingPages\LandingPageResource;
use App\Filament\Resources\Newsletters\NewsletterResource;
use App\Filament\Resources\Pages\PageResource;
use App\Models\Page;
use App\Support\ContentTemplates\ContentTemplateKind;
use App\Support\ListingHubs\ListingHub;
use Filament\Resources\Pages\ListRecords;
use Filament\Tables\Contracts\HasTable;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Support\Collection;

class ContentTemplateDeleteCopy
{
    public const TEMPLATE_FILES_NOTE = 'The CMS record will be removed, but its Blade and CSS files stay in the project. Delete those files manually in Cursor if you no longer need them. The CMS does not remove them automatically.';

    public const TEMPLATE_RESTORE_NOTE = 'Restoring only brings the CMS record back. The Blade and CSS files were not changed while the item was in trash.';

    public static function appliesTo(?Model $record): bool
    {
        return $record instanceof Model && ContentTemplateKind::tryFromModel($record) !== null;
    }

    public static function livewireManagesTemplateFiles(HasTable $livewire): bool
    {
        if (! $livewire instanceof ListRecords) {
            return false;
        }

        return in_array($livewire->getResource(), [
            PageResource::class,
            IndustryResource::class,
            LandingPageResource::class,
            NewsletterResource::class,
        ], true);
    }

    public static function trashDescription(?Model $record = null, bool $forTemplateModule = false): string
    {
        $bulk = $forTemplateModule && $record === null;

        $base = $bulk
            ? 'Selected items will be moved to trash. You can restore them later from the Trash tab.'
            : 'The item will be moved to trash. You can restore it later from the Trash tab.';

        if ($forTemplateModule || self::appliesTo($record)) {
            $base .= ' '.self::TEMPLATE_FILES_NOTE;
        }

        return self::withListingHubWarning($base, $record, 'trash');
    }

    public static function forceDeleteDescription(?Model $record = null, bool $forTemplateModule = false): string
    {
        $bulk = $forTemplateModule && $record === null;

        $base = $bulk
            ? 'This action cannot be undone. Selected items and their related cleanup rules will be applied permanently.'
            : 'This action cannot be undone. The item and its related cleanup rules will be applied permanently.';

        if ($forTemplateModule || self::appliesTo($record)) {
            $base .= ' '.self::TEMPLATE_FILES_NOTE;
        }

        return self::withListingHubWarning($base, $record, 'trash');
    }

    public static function restoreDescription(?Model $record = null, bool $forTemplateModule = false): string
    {
        $bulk = $forTemplateModule && $record === null;

        $base = $bulk
            ? 'Selected items will be restored and appear in the All listing again.'
            : 'This item will be restored and appear in the All listing again.';

        if ($forTemplateModule || self::appliesTo($record)) {
            $base .= ' '.self::TEMPLATE_RESTORE_NOTE;
        }

        return self::withListingHubWarning($base, $record, 'restore');
    }

    /**
     * @param  iterable<int, mixed>|null  $records
     */
    public static function bulkListingHubWarning(?iterable $records, string $action): ?string
    {
        if ($records === null) {
            return null;
        }

        $hubs = Collection::make($records)
            ->filter(fn (mixed $record): bool => $record instanceof Page && ListingHub::contains((string) $record->slug))
            ->values();

        if ($hubs->isEmpty()) {
            return null;
        }

        $urls = $hubs
            ->map(fn (Page $page): string => ListingHub::publicUrl((string) $page->slug) ?? '/'.$page->slug.'/')
            ->unique()
            ->implode(', ');

        if ($action === 'restore') {
            return 'Warning: restoring listing SEO records will use their SEO on '.$urls.' again.';
        }

        return 'Warning: selected listing SEO records store SEO for '.$urls.'. Those listings stay online. If a listing SEO record is removed, that listing falls back to the built-in SEO until the Page is restored.';
    }

    private static function withListingHubWarning(string $base, ?Model $record, string $action): string
    {
        if (! $record instanceof Page || ! ListingHub::contains((string) $record->slug)) {
            return $base;
        }

        $url = ListingHub::publicUrl((string) $record->slug) ?? '/'.$record->slug.'/';

        if ($action === 'restore') {
            return $base.' Warning: restoring this Page will use its SEO on '.$url.' again.';
        }

        return $base.' Warning: this Page stores SEO for '.$url.'. The listing itself will stay online. If this record is removed, the listing will fall back to the built-in SEO until the Page is restored.';
    }
}
