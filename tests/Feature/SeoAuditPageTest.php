<?php

namespace Tests\Feature;

use App\Filament\Auth\Login;
use App\Filament\Pages\AdminDashboard;
use App\Filament\Pages\SeoAudit;
use App\Filament\Widgets\SeoAuditOverviewWidget;
use App\Models\Blog;
use App\Models\Page;
use App\Models\SeoAuditIssueRemark;
use App\Models\SeoAuditRecord;
use App\Models\SeoMeta;
use App\Models\User;
use App\Support\Seo\SeoAuditIssue;
use App\Support\Seo\SeoAuditQuery;
use App\Support\Seo\SeoAuditRemarkIssue;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Support\Facades\DB;
use Livewire\Livewire;
use Tests\TestCase;

class SeoAuditPageTest extends TestCase
{
    use RefreshDatabase;

    protected function setUp(): void
    {
        parent::setUp();

        SeoAuditQuery::clearCachedSummary();
    }

    public function test_guests_and_authors_cannot_open_the_seo_audit(): void
    {
        $this->get('/admin/seo-audit')->assertRedirect('/'.Login::ROUTE_PATH);

        $author = User::factory()->create([
            'role' => User::ROLE_AUTHOR,
        ]);

        $this->actingAs($author)
            ->get('/admin/seo-audit')
            ->assertForbidden();
    }

    public function test_administrators_can_review_issues_without_changing_seo_data(): void
    {
        $admin = User::factory()->create([
            'role' => User::ROLE_ADMINISTRATOR,
        ]);

        $blog = Blog::factory()->published()->create(['title' => 'Needs a description']);
        $blog->seoMeta()->create([
            'meta_title' => 'Needs a description',
            'meta_description' => null,
            'og_image' => 'https://example.com/og.jpg',
            'robots_index' => 'index',
        ]);

        $page = Page::factory()->published()->create(['title' => 'Needs a title']);
        $page->seoMeta()->create([
            'meta_title' => null,
            'meta_description' => 'Page description',
            'og_image' => 'https://example.com/page-og.jpg',
            'robots_index' => 'index',
        ]);

        $clean = Blog::factory()->published()->create(['title' => 'Already complete']);
        $clean->seoMeta()->create([
            'meta_title' => 'Already complete',
            'meta_description' => 'Complete description',
            'og_image' => 'https://example.com/complete.jpg',
            'robots_index' => 'index',
        ]);

        $seoBefore = $this->seoSnapshot();
        $mediaBefore = SeoMeta::query()->count();

        $this->actingAs($admin);

        $this->assertFalse(SeoAuditOverviewWidget::isDiscovered());
        $this->get('/admin')->assertOk()->assertDontSee('Published records included in this audit');

        $this->get('/admin/seo-audit')
            ->assertOk()
            ->assertSee('SEO audit')
            ->assertSee('Remarks are administrative notes only and do not change SEO settings or content.')
            ->assertSee('Needs a description')
            ->assertSee('Missing meta description')
            ->assertSee('/admin/blogs/'.$blog->id.'/edit')
            ->assertDontSee('Already complete');

        Livewire::test(SeoAudit::class)
            ->assertCanSeeTableRecords([
                $this->auditRecord('blog', $blog->id),
                $this->auditRecord('page', $page->id),
            ])
            ->filterTable('content_type', 'page')
            ->assertCanSeeTableRecords([$this->auditRecord('page', $page->id)])
            ->assertCanNotSeeTableRecords([$this->auditRecord('blog', $blog->id)])
            ->filterTable('content_type', null)
            ->filterTable('issue', SeoAuditIssue::SeoTitle)
            ->assertCanSeeTableRecords([$this->auditRecord('page', $page->id)])
            ->assertCanNotSeeTableRecords([$this->auditRecord('blog', $blog->id)]);

        $this->assertSame($seoBefore, $this->seoSnapshot());
        $this->assertSame($mediaBefore, SeoMeta::query()->count());
        $this->assertSame(0, DB::table('media')->count());
    }

    public function test_issue_stat_links_carry_the_issue_filter(): void
    {
        $admin = User::factory()->create([
            'role' => User::ROLE_ADMINISTRATOR,
        ]);
        $this->actingAs($admin);

        $url = SeoAudit::pageUrl('issues', [
            'issue' => ['value' => SeoAuditIssue::UnexpectedNoindex->value],
        ]);

        $this->assertStringContainsString('unexpected_noindex', $url);
        $this->assertStringContainsString('scope=issues', $url);

        $this->get($url)
            ->assertOk()
            ->assertSee('Unexpected noindex');
    }

    public function test_scope_all_shows_clean_published_records(): void
    {
        $admin = User::factory()->create([
            'role' => User::ROLE_ADMINISTRATOR,
        ]);

        $clean = Blog::factory()->published()->create(['title' => 'Published clean record']);
        $clean->seoMeta()->create([
            'meta_title' => 'Published clean record',
            'meta_description' => 'Complete description',
            'og_image' => 'https://example.com/complete.jpg',
            'robots_index' => 'index',
        ]);

        $this->actingAs($admin);

        Livewire::test(SeoAudit::class)
            ->assertSet('scope', 'issues')
            ->assertCanNotSeeTableRecords([$this->auditRecord('blog', $clean->id)])
            ->set('scope', 'all')
            ->assertCanSeeTableRecords([$this->auditRecord('blog', $clean->id)]);

        $this->get(SeoAudit::pageUrl('all'))
            ->assertOk()
            ->assertSee('Published clean record');
    }

    public function test_administrators_can_save_remarks_without_changing_seo_meta(): void
    {
        $admin = User::factory()->create([
            'role' => User::ROLE_ADMINISTRATOR,
        ]);

        $blog = Blog::factory()->published()->create(['title' => 'Remark target']);
        $blog->seoMeta()->create([
            'meta_title' => 'Remark target',
            'meta_description' => null,
            'og_image' => 'https://example.com/og.jpg',
            'robots_index' => 'index',
        ]);

        $seoBefore = $this->seoSnapshot();
        $this->actingAs($admin);

        Livewire::test(SeoAudit::class)
            ->callTableAction('remarks', $this->auditRecord('blog', $blog->id), data: [
                SeoAuditRemarkIssue::MissingMetaDescription->value => 'Needs marketing copy',
            ])
            ->assertNotified();

        $this->assertDatabaseHas('seo_audit_issue_remarks', [
            'audit_key' => 'blog:'.$blog->id,
            'issue_key' => SeoAuditRemarkIssue::MissingMetaDescription->value,
            'body' => 'Needs marketing copy',
            'created_by_user_id' => $admin->id,
            'updated_by_user_id' => $admin->id,
        ]);

        $this->assertSame($seoBefore, $this->seoSnapshot());
    }

    public function test_authors_cannot_save_remarks(): void
    {
        $author = User::factory()->create([
            'role' => User::ROLE_AUTHOR,
        ]);

        $blog = Blog::factory()->published()->create(['title' => 'Forbidden remark']);
        $blog->seoMeta()->create([
            'meta_title' => 'Forbidden remark',
            'meta_description' => null,
            'og_image' => 'https://example.com/og.jpg',
            'robots_index' => 'index',
        ]);

        SeoAuditIssueRemark::factory()->create([
            'audit_key' => 'blog:'.$blog->id,
            'content_type' => 'blog',
            'record_id' => $blog->id,
        ]);

        $this->actingAs($author);

        Livewire::test(SeoAudit::class)
            ->assertForbidden();
    }

    public function test_dashboard_does_not_mount_the_audit_widget(): void
    {
        $admin = User::factory()->create([
            'role' => User::ROLE_ADMINISTRATOR,
        ]);

        $this->actingAs($admin);

        $this->assertNotContains(SeoAuditOverviewWidget::class, app(AdminDashboard::class)->getWidgets());
    }

    private function auditRecord(string $type, int $id): SeoAuditRecord
    {
        return SeoAuditRecord::audited()->where(SeoAuditRecord::qualifiedColumn('audit_key'), $type.':'.$id)->firstOrFail();
    }

    /**
     * @return list<array<string, mixed>>
     */
    private function seoSnapshot(): array
    {
        return SeoMeta::query()
            ->orderBy('id')
            ->get([
                'id',
                'metable_type',
                'metable_id',
                'meta_title',
                'meta_description',
                'og_image',
                'robots_index',
                'custom_meta_robots',
                'updated_at',
            ])
            ->map(fn (SeoMeta $seo): array => [
                'id' => $seo->id,
                'metable_type' => $seo->metable_type,
                'metable_id' => $seo->metable_id,
                'meta_title' => $seo->meta_title,
                'meta_description' => $seo->meta_description,
                'og_image' => $seo->og_image,
                'robots_index' => $seo->robots_index,
                'custom_meta_robots' => $seo->custom_meta_robots,
                'updated_at' => $seo->updated_at?->toJSON(),
            ])
            ->all();
    }
}
