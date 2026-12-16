<?php

namespace Tests\Feature;

use App\Models\Article;
use App\Models\Blog;
use App\Models\CaseStudy;
use App\Models\Category;
use App\Models\Ebook;
use App\Models\PressRelease;
use App\Models\WhitePaper;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Validation\ValidationException;
use PHPUnit\Framework\Attributes\DataProvider;
use Tests\TestCase;

class EditorialCategoryModuleTest extends TestCase
{
    use RefreshDatabase;

    public function test_module_for_editorial_model_maps_blog(): void
    {
        $this->assertSame(Category::MODULE_BLOG, Category::moduleForEditorialModel(Blog::class));
    }

    /**
     * @return array<string, array{class-string<Model>, string, string}>
     */
    public static function editorialModelsProvider(): array
    {
        return [
            'blog' => [Blog::class, Category::MODULE_BLOG, 'blogs'],
            'article' => [Article::class, Category::MODULE_ARTICLE, 'articles'],
            'case study' => [CaseStudy::class, Category::MODULE_CASE_STUDY, 'caseStudies'],
            'ebook' => [Ebook::class, Category::MODULE_EBOOK, 'ebooks'],
            'press release' => [PressRelease::class, Category::MODULE_PRESS_RELEASE, 'pressReleases'],
            'white paper' => [WhitePaper::class, Category::MODULE_WHITE_PAPER, 'whitePapers'],
        ];
    }

    #[DataProvider('editorialModelsProvider')]
    public function test_allows_category_matching_content_module(
        string $modelClass,
        string $module,
        string $relationName,
    ): void {
        $this->assertSame($module, Category::moduleForEditorialModel($modelClass));

        $category = Category::query()->create([
            'name' => 'Module Match',
            'slug' => 'module-match-'.$module,
            'module' => $module,
        ]);

        $record = $this->createEditorialRecord($modelClass, [
            'category_id' => $category->id,
        ]);

        $this->assertSame($category->id, $record->category_id);

        $related = $category->{$relationName}()->get();
        $this->assertTrue($related->contains($record));
    }

    #[DataProvider('editorialModelsProvider')]
    public function test_allows_null_category(string $modelClass, string $module, string $relationName): void
    {
        unset($relationName);

        $record = $this->createEditorialRecord($modelClass, [
            'category_id' => null,
        ]);

        $this->assertNull($record->category_id);
    }

    #[DataProvider('editorialModelsProvider')]
    public function test_rejects_category_from_wrong_module(string $modelClass, string $module, string $relationName): void
    {
        unset($relationName);

        $wrongCategory = Category::query()->create([
            'name' => 'Wrong Module',
            'slug' => 'wrong-for-'.$module,
            'module' => Category::MODULE_BLOG,
        ]);

        if ($module === Category::MODULE_BLOG) {
            $wrongCategory = Category::query()->create([
                'name' => 'Article Only',
                'slug' => 'article-only-for-blog-test',
                'module' => Category::MODULE_ARTICLE,
            ]);
        }

        try {
            $this->createEditorialRecord($modelClass, [
                'category_id' => $wrongCategory->id,
            ]);
            $this->fail('Expected ValidationException was not thrown.');
        } catch (ValidationException $exception) {
            $this->assertArrayHasKey('category_id', $exception->errors());
        }
    }

    /**
     * @param  class-string<Model>  $modelClass
     * @param  array<string, mixed>  $overrides
     */
    private function createEditorialRecord(string $modelClass, array $overrides = []): Model
    {
        $slug = 'test-'.str_replace('_', '-', $overrides['slug'] ?? uniqid('', true));

        $defaults = [
            'title' => 'Test record',
            'slug' => $slug,
            'template' => 'default',
            'status' => 'draft',
            'content' => 'Test content body.',
        ];

        return $modelClass::query()->create(array_merge($defaults, $overrides));
    }
}