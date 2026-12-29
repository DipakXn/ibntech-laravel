<?php

namespace App\Support\MediaLibrary;

use App\Filament\Pages\WebsiteSettings;
use App\Filament\Resources\Articles\ArticleResource;
use App\Filament\Resources\Blogs\BlogResource;
use App\Filament\Resources\CaseStudies\CaseStudyResource;
use App\Filament\Resources\Ebooks\EbookResource;
use App\Filament\Resources\Industries\IndustryResource;
use App\Filament\Resources\LandingPages\LandingPageResource;
use App\Filament\Resources\Newsletters\NewsletterResource;
use App\Filament\Resources\Pages\PageResource;
use App\Filament\Resources\PressReleases\PressReleaseResource;
use App\Filament\Resources\Testimonials\TestimonialResource;
use App\Filament\Resources\WhitePapers\WhitePaperResource;
use App\Models\Article;
use App\Models\Blog;
use App\Models\CaseStudy;
use App\Models\Ebook;
use App\Models\Industry;
use App\Models\LandingPage;
use App\Models\MediaLibrary;
use App\Models\MediaLibraryReference;
use App\Models\Newsletter;
use App\Models\Page;
use App\Models\PressRelease;
use App\Models\SeoMeta;
use App\Models\Testimonial;
use App\Models\WebsiteSetting;
use App\Models\WhitePaper;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Support\Collection;
use Illuminate\Support\HtmlString;
use Illuminate\Support\Str;
use RuntimeException;
use Spatie\MediaLibrary\MediaCollections\Models\Media;

class MediaLibraryUsage
{
    public const COPIED_FROM = 'copied_from_media_id';

    public const LIBRARY_MEDIA_ID = 'library_media_id';

    /**
     * @var array<class-string<Model>, class-string>
     */
    private const RESOURCES = [
        Article::class => ArticleResource::class,
        Blog::class => BlogResource::class,
        CaseStudy::class => CaseStudyResource::class,
        Ebook::class => EbookResource::class,
        Industry::class => IndustryResource::class,
        LandingPage::class => LandingPageResource::class,
        Newsletter::class => NewsletterResource::class,
        Page::class => PageResource::class,
        PressRelease::class => PressReleaseResource::class,
        Testimonial::class => TestimonialResource::class,
        WhitePaper::class => WhitePaperResource::class,
    ];

    /**
     * @var list<class-string<Model>>
     */
    private const CONTENT_MODELS = [
        Article::class,
        Blog::class,
        CaseStudy::class,
        Ebook::class,
        PressRelease::class,
        WhitePaper::class,
    ];

    public function __construct(
        private MediaLibraryLegacyContentReferences $legacyContentReferences,
    ) {}

    /**
     * @return list<class-string<Model>>
     */
    public static function contentModels(): array
    {
        return self::CONTENT_MODELS;
    }

    public function listHtml(Media $media): HtmlString
    {
        $parts = [$this->linkHtml($this->describe($media->model))];

        if ($media->model_type === MediaLibrary::class) {
            $copied = collect($this->references($media))
                ->filter(fn (array $reference): bool => ($reference['reason'] ?? '') === 'Copied to');

            if ($copied->isEmpty()) {
                $parts[] = '<span>Not used by content yet.</span>';
            }

            foreach ($copied as $reference) {
                $parts[] = '<span>Copied to '.$this->linkHtml($reference).'</span>';
            }
        }

        return new HtmlString(implode('<br>', $parts));
    }

    public function detailHtml(Media $media): HtmlString
    {
        $references = $this->references($media);

        $parts = [
            '<div><strong>Stored as</strong><br>'.$this->linkHtml($this->describe($media->model)).'</div>',
        ];

        foreach ($references as $reference) {
            $parts[] = '<div><strong>'.$reference['reason'].'</strong><br>'.$this->linkHtml($reference).'</div>';
        }

        if ($media->model_type === MediaLibrary::class && $references === []) {
            $parts[] = '<div>Not used by content yet.</div>';
        }

        return new HtmlString(implode('', $parts));
    }

    public function canDelete(Media $media): bool
    {
        return $this->deletionBlockReason($media) === null;
    }

    public function deletionBlockReason(Media $media): ?string
    {
        if ($media->model_type !== MediaLibrary::class) {
            return 'This file belongs to existing content. Remove it from that record instead of deleting it here.';
        }

        $references = $this->references($media);

        if ($references === []) {
            return null;
        }

        $labels = array_map(fn (array $reference): string => $reference['label'], $references);

        return 'This file is in use by '.implode(', ', $labels).'. Remove those uses before deleting it.';
    }

    public function delete(Media $media): void
    {
        $reason = $this->deletionBlockReason($media);

        if ($reason !== null) {
            throw new RuntimeException($reason);
        }

        $media->delete();
    }

    /**
     * @return Collection<int, Media>
     */
    public function copies(Media $media): Collection
    {
        return Media::query()
            ->whereKeyNot($media->getKey())
            ->where('custom_properties->'.self::COPIED_FROM, $media->getKey())
            ->with('model')
            ->get();
    }

    /**
     * @return list<array{label: string, url: ?string, reason: string}>
     */
    public function references(Media $media): array
    {
        $references = $this->indexedReferences($media);

        if ($media->model_type === MediaLibrary::class && ! MediaLibraryReferencesState::verified()) {
            $references = $this->mergeReferences($references, $this->legacyIndexedReferences($media));
        }

        return $references;
    }

    /**
     * @return list<array{label: string, url: ?string, reason: string}>
     */
    private function indexedReferences(Media $media): array
    {
        $references = [];

        MediaLibraryReference::query()
            ->where('media_id', $media->getKey())
            ->with(['referencer'])
            ->orderBy('kind')
            ->each(function (MediaLibraryReference $row) use (&$references): void {
                $referencer = $row->referencer;

                if (! $referencer instanceof Model) {
                    return;
                }

                $described = $this->describe($referencer);
                $described['reason'] = $row->kind === MediaLibraryReference::KIND_COPIED_TO
                    ? 'Copied to'
                    : 'Referenced in';
                $described['referencer_type'] = $referencer::class;
                $described['referencer_id'] = (int) $referencer->getKey();
                $references[] = $described;
            });

        return $this->dedupeReferences($references);
    }

    /**
     * @return list<array{label: string, url: ?string, reason: string}>
     */
    private function legacyIndexedReferences(Media $media): array
    {
        $references = [];

        foreach ($this->legacyContentReferences->referencersForLibraryMedia($media) as $row) {
            $class = $row['referencer_type'];
            $record = $class::query()->withTrashed()->find($row['referencer_id']);

            if (! $record instanceof Model) {
                continue;
            }

            $described = $this->describe($record);
            $described['reason'] = 'Referenced in';
            $described['referencer_type'] = $record::class;
            $described['referencer_id'] = (int) $record->getKey();
            $references[] = $described;
        }

        return $references;
    }

    /**
     * @param  list<array{label: string, url: ?string, reason: string}>  $primary
     * @param  list<array{label: string, url: ?string, reason: string}>  $secondary
     * @return list<array{label: string, url: ?string, reason: string}>
     */
    private function mergeReferences(array $primary, array $secondary): array
    {
        return $this->dedupeReferences(array_merge($primary, $secondary));
    }

    /**
     * @param  list<array{label: string, url: ?string, reason: string}>  $references
     * @return list<array{label: string, url: ?string, reason: string}>
     */
    private function dedupeReferences(array $references): array
    {
        $seen = [];
        $deduped = [];

        foreach ($references as $reference) {
            $type = (string) ($reference['referencer_type'] ?? '');
            $id = (string) ($reference['referencer_id'] ?? '');
            $key = ($type !== '' && $id !== '')
                ? $type.'|'.$id
                : ($reference['reason'] ?? '').'|'.($reference['label'] ?? '');

            if (isset($seen[$key])) {
                continue;
            }

            $seen[$key] = true;
            $deduped[] = $reference;
        }

        return $deduped;
    }

    /**
     * @return array{label: string, url: ?string}
     */
    private function describe(?Model $model): array
    {
        if (! $model) {
            return ['label' => 'Missing record', 'url' => null];
        }

        if ($model instanceof SeoMeta) {
            $parent = $model->metable;
            $described = $this->describe($parent instanceof Model ? $parent : null);
            $described['label'] = 'SEO on '.$described['label'];

            return $described;
        }

        return [
            'label' => $this->label($model),
            'url' => $this->editUrl($model),
        ];
    }

    private function label(Model $model): string
    {
        if ($model instanceof MediaLibrary) {
            return 'Media Library';
        }

        if ($model instanceof WebsiteSetting) {
            return 'Website settings';
        }

        $name = $model->getAttribute('title')
            ?? $model->getAttribute('customer_name')
            ?? $model->getAttribute('site_name')
            ?? $model->getAttribute('name');

        $label = Str::headline(class_basename($model));

        if (is_string($name) && trim($name) !== '') {
            $label .= ': '.trim($name);
        }

        if (method_exists($model, 'trashed') && $model->trashed()) {
            $label .= ' (trashed)';
        }

        return $label;
    }

    private function editUrl(Model $model): ?string
    {
        try {
            if ($model instanceof WebsiteSetting) {
                return WebsiteSettings::getUrl();
            }

            $resource = self::RESOURCES[$model::class] ?? null;

            if ($resource === null || ! $model->exists || ! $resource::canEdit($model)) {
                return null;
            }

            return $resource::getUrl('edit', ['record' => $model]);
        } catch (\Throwable) {
            return null;
        }
    }

    /**
     * @param  array{label: string, url: ?string}  $entry
     */
    private function linkHtml(array $entry): string
    {
        $label = e($entry['label']);

        if (blank($entry['url'])) {
            return $label;
        }

        return '<a href="'.e($entry['url']).'" class="text-primary-600 underline">'.$label.'</a>';
    }
}