<?php

namespace Tests\Feature;

use App\CmsPreview\CmsPreviewType;
use App\Models\Page;
use App\Repositories\ArticleRepository;
use App\Repositories\CaseStudyRepository;
use App\Repositories\EbookRepository;
use App\Repositories\IndustryRepository;
use App\Repositories\LandingPageRepository;
use App\Repositories\NewsletterRepository;
use App\Repositories\PageRepository;
use App\Repositories\PressReleaseRepository;
use App\Repositories\WhitePaperRepository;
use App\Services\PublicContent\PublicContentCacheService;
use Illuminate\Foundation\Testing\RefreshDatabase;
use PHPUnit\Framework\Attributes\DataProvider;
use Tests\TestCase;

class PublicContentCacheInvalidationTest extends TestCase
{
    use RefreshDatabase;

    /**
     * @return array<string, array{0: string, 1: class-string}>
     */
    public static function cachedContentModules(): array
    {
        $repositories = [
            CmsPreviewType::Page->value => PageRepository::class,
            CmsPreviewType::Industry->value => IndustryRepository::class,
            CmsPreviewType::Article->value => ArticleRepository::class,
            CmsPreviewType::CaseStudy->value => CaseStudyRepository::class,
            CmsPreviewType::Ebook->value => EbookRepository::class,
            CmsPreviewType::WhitePaper->value => WhitePaperRepository::class,
            CmsPreviewType::PressRelease->value => PressReleaseRepository::class,
            CmsPreviewType::LandingPage->value => LandingPageRepository::class,
            CmsPreviewType::Newsletter->value => NewsletterRepository::class,
        ];

        $cases = [];

        foreach ($repositories as $type => $repository) {
            $cases[$type] = [$type, $repository];
        }

        return $cases;
    }

    #[DataProvider('cachedContentModules')]
    public function test_updated_content_is_visible_immediately_after_save(string $type, string $repositoryClass): void
    {
        $previewType = CmsPreviewType::from($type);
        $modelClass = $previewType->modelClass();

        $record = $modelClass::query()->create(array_merge($this->baseAttributes($previewType, 'Before'), [
            'status' => 'published',
            'published_at' => now()->subDay(),
        ]));

        /** @var PageRepository|IndustryRepository|ArticleRepository|CaseStudyRepository|EbookRepository|WhitePaperRepository|PressReleaseRepository|LandingPageRepository|NewsletterRepository $repository */
        $repository = app($repositoryClass);

        $this->assertSame('Before', $repository->findPublishedBySlug($record->slug)?->title);
        $this->assertSame('Before', $repository->findPublishedBySlug($record->slug)?->title);

        $record->update(['title' => 'After']);

        $this->assertSame('After', $repository->findPublishedBySlug($record->slug)?->title);
    }

    public function test_home_page_cache_is_refreshed_after_update(): void
    {
        $page = Page::query()->create(array_merge($this->baseAttributes(CmsPreviewType::Page, 'Before'), [
            'slug' => PublicContentCacheService::PAGE_HOME_SLUG,
            'status' => 'published',
            'published_at' => now()->subDay(),
        ]));

        $repository = app(PageRepository::class);

        $this->assertSame('Before', $repository->getHomePage()?->title);
        $this->assertSame('Before', $repository->getHomePage()?->title);

        $page->update(['title' => 'After']);

        $this->assertSame('After', $repository->getHomePage()?->title);
    }

    public function test_slug_change_clears_stale_cache_for_old_and_new_slugs(): void
    {
        $article = CmsPreviewType::Article->modelClass()::query()->create(array_merge(
            $this->baseAttributes(CmsPreviewType::Article, 'Article title'),
            [
                'slug' => 'original-article-slug',
                'status' => 'published',
                'published_at' => now()->subDay(),
            ],
        ));

        $repository = app(ArticleRepository::class);

        $this->assertNotNull($repository->findPublishedBySlug('original-article-slug'));

        $article->update([
            'slug' => 'renamed-article-slug',
            'title' => 'Renamed title',
        ]);

        $this->assertNull($repository->findPublishedBySlug('original-article-slug'));
        $this->assertSame('Renamed title', $repository->findPublishedBySlug('renamed-article-slug')?->title);
    }

    public function test_page_slug_change_clears_home_cache_when_leaving_home_slug(): void
    {
        $page = Page::query()->create(array_merge($this->baseAttributes(CmsPreviewType::Page, 'Home before'), [
            'slug' => PublicContentCacheService::PAGE_HOME_SLUG,
            'status' => 'published',
            'published_at' => now()->subDay(),
        ]));

        $repository = app(PageRepository::class);

        $this->assertSame('Home before', $repository->getHomePage()?->title);

        $page->update([
            'slug' => 'former-home',
            'title' => 'No longer home',
        ]);

        $this->assertNull($repository->getHomePage());
        $this->assertSame('No longer home', $repository->findPublishedBySlug('former-home')?->title);
    }

    public function test_soft_deleted_content_is_removed_from_cache(): void
    {
        $pressRelease = CmsPreviewType::PressRelease->modelClass()::query()->create(array_merge(
            $this->baseAttributes(CmsPreviewType::PressRelease, 'Press release'),
            [
                'status' => 'published',
                'published_at' => now()->subDay(),
            ],
        ));

        $repository = app(PressReleaseRepository::class);

        $this->assertNotNull($repository->findPublishedBySlug($pressRelease->slug));

        $pressRelease->delete();

        $this->assertNull($repository->findPublishedBySlug($pressRelease->slug));
    }

    /**
     * @return array<string, mixed>
     */
    protected function baseAttributes(CmsPreviewType $type, string $title): array
    {
        $attributes = [
            'title' => $title,
            'slug' => str($title)->slug()->toString(),
            'status' => 'draft',
            'published_at' => null,
        ];
        $paragraph = [['type' => 'paragraph', 'data' => ['content' => '<p>'.$title.'</p>']]];

        return match ($type) {
            CmsPreviewType::Page => $attributes + ['template' => 'about'],
            CmsPreviewType::Blog => $attributes + ['template' => 'default', 'content' => $paragraph],
            CmsPreviewType::Article => $attributes + ['template' => 'default', 'content' => $paragraph],
            CmsPreviewType::CaseStudy => $attributes + ['template' => 'default', 'content' => $paragraph],
            CmsPreviewType::PressRelease => $attributes + ['template' => 'default', 'content' => $paragraph],
            CmsPreviewType::Ebook => $attributes + ['template' => 'default', 'content' => $paragraph],
            CmsPreviewType::WhitePaper => $attributes + ['template' => 'default', 'content' => $paragraph],
            CmsPreviewType::LandingPage => $attributes + ['template' => 'vapt-audit-services'],
            CmsPreviewType::Newsletter => $attributes + ['template' => 'vciso-as-a-service'],
            CmsPreviewType::Industry => $attributes + ['template' => 'real-estate-and-construction'],
        };
    }
}
