<?php

namespace Database\Factories;

use App\Models\Blog;
use App\Models\SeoMeta;
use Illuminate\Database\Eloquent\Factories\Factory;

/**
 * @extends Factory<SeoMeta>
 */
class SeoMetaFactory extends Factory
{
    protected $model = SeoMeta::class;

    public function definition(): array
    {
        return [
            'metable_type' => Blog::class,
            'metable_id' => Blog::factory(),
            'meta_title' => fake()->sentence(3),
            'meta_description' => fake()->sentence(12),
        ];
    }
}