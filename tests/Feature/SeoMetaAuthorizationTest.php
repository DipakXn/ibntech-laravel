<?php

namespace Tests\Feature;

use App\Filament\Resources\Blogs\Pages\EditBlog;
use App\Models\Blog;
use App\Models\SeoMeta;
use App\Models\User;
use App\Models\WebsiteSetting;
use App\Services\WebsiteSettingService;
use Filament\Facades\Filament;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Validation\ValidationException;
use Livewire\Livewire;
use Tests\TestCase;

class SeoMetaAuthorizationTest extends TestCase
{
    use RefreshDatabase;
    public function test_author_cannot_persist_custom_head_code_or_json_ld_on_seo_meta(): void
    {
        $blog = $this->blog();
        $seo = $this->seoMetaFor($blog, [
            'custom_head_code' => '<script>admin</script>',
            'json_ld' => '{"@type":"FAQPage"}',
        ]);

        $author = User::factory()->create(['role' => User::ROLE_AUTHOR, 'is_active' => true]);

        $this->actingAs($author);

        $seo->custom_head_code = '<script>author-xss</script>';
        $seo->json_ld = '{"@type":"Malicious"}';
        $seo->meta_title = 'Author updated title';
        $seo->save();

        $seo->refresh();

        $this->assertSame('<script>admin</script>', $seo->custom_head_code);
        $this->assertSame('{"@type":"FAQPage"}', $seo->json_ld);
        $this->assertSame('Author updated title', $seo->meta_title);
    }

    public function test_administrator_can_persist_custom_head_code_and_valid_json_ld(): void
    {
        $blog = $this->blog();
        $seo = $this->seoMetaFor($blog);

        $admin = User::factory()->create(['role' => User::ROLE_ADMINISTRATOR, 'is_active' => true]);

        $this->actingAs($admin);

        $seo->custom_head_code = '<meta name="x-test" content="1">';
        $seo->json_ld = '{"@context":"https://schema.org","@type":"FAQPage"}';
        $seo->save();

        $seo->refresh();

        $this->assertSame('<meta name="x-test" content="1">', $seo->custom_head_code);
        $this->assertSame('{"@context":"https://schema.org","@type":"FAQPage"}', $seo->json_ld);
    }

    public function test_administrator_cannot_save_invalid_json_ld(): void
    {
        $blog = $this->blog();
        $seo = $this->seoMetaFor($blog);

        $admin = User::factory()->create(['role' => User::ROLE_ADMINISTRATOR, 'is_active' => true]);

        $this->actingAs($admin);

        $seo->json_ld = 'not-json';

        $this->expectException(ValidationException::class);
        $seo->save();
    }

    public function test_author_cannot_update_website_setting_script_snippets(): void
    {
        $settings = WebsiteSetting::query()->create(
            array_merge(app(WebsiteSettingService::class)->defaultAttributes(), [
                'custom_head_code' => '<!-- admin head -->',
                'custom_body_end_code' => '<!-- admin body -->',
            ])
        );

        $author = User::factory()->create(['role' => User::ROLE_AUTHOR, 'is_active' => true]);

        $this->actingAs($author);

        $settings->custom_head_code = '<script>author</script>';
        $settings->custom_body_end_code = '<script>author-body</script>';
        $settings->site_name = 'Author renamed site';
        $settings->save();

        $settings->refresh();

        $this->assertSame('<!-- admin head -->', $settings->custom_head_code);
        $this->assertSame('<!-- admin body -->', $settings->custom_body_end_code);
        $this->assertSame('Author renamed site', $settings->site_name);
    }

    public function test_administrator_can_update_website_setting_script_snippets(): void
    {
        $settings = WebsiteSetting::query()->create(app(WebsiteSettingService::class)->defaultAttributes());

        $admin = User::factory()->create(['role' => User::ROLE_ADMINISTRATOR, 'is_active' => true]);

        $this->actingAs($admin);

        $settings->custom_head_code = '<!-- new head -->';
        $settings->save();

        $settings->refresh();

        $this->assertSame('<!-- new head -->', $settings->custom_head_code);
    }

    public function test_edit_blog_hides_raw_json_ld_and_custom_head_fields_for_authors(): void
    {
        $blog = $this->blog();
        $this->seoMetaFor($blog);

        $author = User::factory()->create(['role' => User::ROLE_AUTHOR, 'is_active' => true]);

        $this->actingAs($author);
        Filament::setCurrentPanel('admin');

        Livewire::test(EditBlog::class, ['record' => $blog->getKey()])
            ->assertDontSee('JSON-LD (raw)')
            ->assertDontSee('Custom Head Code (raw)');
    }

    private function blog(): Blog
    {
        return Blog::query()->create([
            'title' => 'SEO auth post',
            'slug' => 'seo-auth-post',
            'template' => 'default',
            'content' => [],
            'status' => 'draft',
        ]);
    }

    /**
     * @param  array<string, mixed>  $attributes
     */
    private function seoMetaFor(Blog $blog, array $attributes = []): SeoMeta
    {
        return SeoMeta::query()->create(array_merge([
            'metable_type' => Blog::class,
            'metable_id' => $blog->id,
            'meta_title' => 'SEO auth post',
        ], $attributes));
    }
}