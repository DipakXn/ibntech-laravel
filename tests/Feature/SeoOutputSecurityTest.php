<?php

namespace Tests\Feature;

use App\Services\SeoService;
use Tests\TestCase;

class SeoOutputSecurityTest extends TestCase
{
    public function test_layout_neutralizes_json_ld_script_breakout_in_output(): void
    {
        $service = app(SeoService::class);
        $service->setCurrent([
            'meta_title' => 'Test',
            'json_ld' => '{"x":"</script><script>alert(1)</script>"}',
        ]);

        $html = view('partials.seo-structured-data', ['seo' => $service->current()])->render();

        $this->assertStringContainsString('application/ld+json', $html);
        $this->assertDoesNotMatchRegularExpression(
            '/<script type="application\/ld\+json">\s*\{"x":"<\/script>/',
            $html,
        );
    }

    public function test_layout_renders_valid_faq_json_ld_override(): void
    {
        $service = app(SeoService::class);
        $service->setCurrent([
            'meta_title' => 'FAQ Page',
            'json_ld' => '{"@context":"https://schema.org","@type":"FAQPage"}',
        ]);

        $html = view('partials.seo-structured-data', ['seo' => $service->current()])->render();

        $this->assertStringContainsString('FAQPage', $html);
        $this->assertStringContainsString('application/ld+json', $html);
    }
}