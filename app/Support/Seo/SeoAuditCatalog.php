<?php

namespace App\Support\Seo;

use App\Filament\Resources\Articles\ArticleResource;
use App\Filament\Resources\Blogs\BlogResource;
use App\Filament\Resources\CaseStudies\CaseStudyResource;
use App\Filament\Resources\Ebooks\EbookResource;
use App\Filament\Resources\Industries\IndustryResource;
use App\Filament\Resources\LandingPages\LandingPageResource;
use App\Filament\Resources\Newsletters\NewsletterResource;
use App\Filament\Resources\Pages\PageResource;
use App\Filament\Resources\PressReleases\PressReleaseResource;
use App\Filament\Resources\WhitePapers\WhitePaperResource;
use App\Models\Article;
use App\Models\Blog;
use App\Models\CaseStudy;
use App\Models\Ebook;
use App\Models\Industry;
use App\Models\LandingPage;
use App\Models\Newsletter;
use App\Models\Page;
use App\Models\PressRelease;
use App\Models\SeoAuditRecord;
use App\Models\WhitePaper;
use Filament\Resources\Resource;
use Illuminate\Database\Eloquent\Model;
use LogicException;

final class SeoAuditCatalog
{
    /**
     * Confirmation pages from ThankYouPagesTest. A slug is exempt only when it is in this list.
     *
     * @var list<string>
     */
    public const THANK_YOU_PAGE_SLUGS = [
        'thank-you',
        'thank-you-brochures-download',
        'thank-you-download',
        'thank-you-free-trial',
        'thank-you-for-ap-ar-management',
        'thank-you-for-construction-services-consultation',
        'thank-you-for-free-trail',
        'thank-you-for-ipa',
        'thank-you-for-bookkeeping',
        'thank-you-for-cloud',
        'thank-you-for-cybersecurity',
        'thank-you-for-payroll-service',
        'thank-you-for-tax-preparation',
    ];

    /**
     * @return list<array{key: string, label: string, model: class-string<Model>, resource: class-string<Resource>, noindexExemption: string}>
     */
    public static function types(): array
    {
        return [
            self::definition('blog', 'Blog', Blog::class, BlogResource::class, 'none'),
            self::definition('article', 'Article', Article::class, ArticleResource::class, 'none'),
            self::definition('case-study', 'Case study', CaseStudy::class, CaseStudyResource::class, 'none'),
            self::definition('ebook', 'eBook', Ebook::class, EbookResource::class, 'none'),
            self::definition('press-release', 'Press release', PressRelease::class, PressReleaseResource::class, 'none'),
            self::definition('white-paper', 'White paper', WhitePaper::class, WhitePaperResource::class, 'none'),
            self::definition('page', 'Page', Page::class, PageResource::class, 'page'),
            self::definition('industry', 'Industry', Industry::class, IndustryResource::class, 'none'),
            self::definition('landing-page', 'Landing page', LandingPage::class, LandingPageResource::class, 'landing'),
            self::definition('newsletter', 'Newsletter', Newsletter::class, NewsletterResource::class, 'none'),
        ];
    }

    /**
     * @return array<string, string>
     */
    public static function typeOptions(): array
    {
        $options = [];

        foreach (self::types() as $type) {
            $options[$type['key']] = $type['label'];
        }

        return $options;
    }

    /**
     * @return array{key: string, label: string, model: class-string<Model>, resource: class-string<Resource>, noindexExemption: string}
     */
    public static function find(string $key): array
    {
        foreach (self::types() as $type) {
            if ($type['key'] === $key) {
                return $type;
            }
        }

        throw new LogicException('Unknown SEO audit content type ['.$key.'].');
    }

    public static function editUrl(SeoAuditRecord $record): ?string
    {
        $type = self::find((string) $record->content_type);

        if (! $type['resource']::canViewAny()) {
            return null;
        }

        return $type['resource']::getUrl('edit', ['record' => $record->record_id]);
    }

    /**
     * @param  class-string<Model>  $model
     * @param  class-string<Resource>  $resource
     * @param  'none'|'page'|'landing'  $noindexExemption
     * @return array{key: string, label: string, model: class-string<Model>, resource: class-string<Resource>, noindexExemption: string}
     */
    private static function definition(string $key, string $label, string $model, string $resource, string $noindexExemption): array
    {
        return [
            'key' => $key,
            'label' => $label,
            'model' => $model,
            'resource' => $resource,
            'noindexExemption' => $noindexExemption,
        ];
    }
}
