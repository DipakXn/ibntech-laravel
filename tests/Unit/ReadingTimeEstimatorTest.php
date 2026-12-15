<?php

namespace Tests\Unit;

use App\Models\Blog;
use App\Models\Page;
use App\Models\SeoMeta;
use App\Support\Seo\ReadingTimeEstimator;
use Tests\TestCase;

class ReadingTimeEstimatorTest extends TestCase
{
    public function test_it_estimates_blog_read_time_from_block_content(): void
    {
        $blog = new Blog([
            'title' => 'Read Time Test',
            'content' => [
                [
                    'type' => 'paragraph',
                    'data' => ['content' => '<p>'.str_repeat('word ', 440).'</p>'],
                ],
            ],
        ]);

        $estimator = new ReadingTimeEstimator;

        $this->assertSame(2, $estimator->estimateForModel($blog));
    }

    public function test_it_estimates_reading_time_from_page_templates(): void
    {
        $page = new Page([
            'title' => 'VAPT Services',
            'slug' => 'vapt-services',
            'template' => 'vapt-services',
        ]);
        $page->setRelation('seoMeta', new SeoMeta([
            'meta_title' => 'VAPT Services',
        ]));

        $estimator = new ReadingTimeEstimator;
        $minutes = $estimator->estimateForModel($page);

        $this->assertNotNull($minutes);
        $this->assertGreaterThanOrEqual(1, $minutes);
    }
}