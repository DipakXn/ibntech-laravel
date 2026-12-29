<?php

namespace Tests\Unit;

use App\Models\Blog;
use App\Models\SeoAuditIssueRemark;
use App\Models\SeoAuditRecord;
use App\Models\User;
use App\Support\Seo\SeoAuditQuery;
use App\Support\Seo\SeoAuditRemarkIssue;
use App\Support\Seo\SeoAuditRemarkService;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Tests\TestCase;

class SeoAuditRemarkServiceTest extends TestCase
{
    use RefreshDatabase;

    protected function setUp(): void
    {
        parent::setUp();

        SeoAuditQuery::clearCachedSummary();
    }

    public function test_upsert_stores_remark_metadata_and_active_filtering(): void
    {
        $admin = User::factory()->create([
            'role' => User::ROLE_ADMINISTRATOR,
        ]);

        $blog = Blog::factory()->published()->create(['title' => 'Needs remark']);
        $blog->seoMeta()->create([
            'meta_title' => 'Needs remark',
            'meta_description' => null,
            'og_image' => 'https://example.com/og.jpg',
            'robots_index' => 'index',
        ]);

        $record = SeoAuditRecord::audited()
            ->where(SeoAuditRecord::qualifiedColumn('audit_key'), 'blog:'.$blog->id)
            ->firstOrFail();

        $this->actingAs($admin);

        $service = app(SeoAuditRemarkService::class);
        $saved = $service->upsert(
            $record,
            SeoAuditRemarkIssue::MissingMetaDescription,
            'Waiting on copywriter',
            $admin,
        );

        $this->assertInstanceOf(SeoAuditIssueRemark::class, $saved);
        $this->assertSame($admin->id, $saved->created_by_user_id);
        $this->assertSame($admin->id, $saved->updated_by_user_id);
        $this->assertSame(1, $service->activeRemarkCount($record));

        $blog->seoMeta->update(['meta_description' => 'Now complete']);
        $resolved = SeoAuditRecord::audited()
            ->where(SeoAuditRecord::qualifiedColumn('audit_key'), 'blog:'.$blog->id)
            ->firstOrFail();

        $this->assertSame(0, $service->activeRemarkCount($resolved));
        $this->assertSame(1, SeoAuditIssueRemark::query()->count());

        $blog->seoMeta->update(['meta_description' => null]);
        $reflagged = SeoAuditRecord::audited()
            ->where(SeoAuditRecord::qualifiedColumn('audit_key'), 'blog:'.$blog->id)
            ->firstOrFail();

        $this->assertSame(1, $service->activeRemarkCount($reflagged));
        $this->assertSame('Waiting on copywriter', $service->activeForRecord($reflagged)->first()?->body);
    }
}