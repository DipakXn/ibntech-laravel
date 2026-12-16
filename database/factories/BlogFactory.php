<?php

namespace Database\Factories;

use App\Models\Blog;
use App\Models\Category;
use App\Support\EditorialPublication;
use Illuminate\Database\Eloquent\Factories\Factory;
use Illuminate\Support\Str;

/**
 * @extends Factory<Blog>
 */
class BlogFactory extends Factory
{
    protected $model = Blog::class;

    public function definition(): array
    {
        $title = fake()->unique()->sentence(4);
        $paragraph = fake()->paragraph();

        return [
            'title' => rtrim($title, '.'),
            'slug' => Str::slug($title),
            'template' => 'default',
            'content' => [
                [
                    'type' => 'paragraph',
                    'data' => ['content' => '<p>'.$paragraph.'</p>'],
                ],
            ],
            'category_id' => null,
            'status' => EditorialPublication::DRAFT,
            'published_at' => null,
        ];
    }

    public function published(): static
    {
        return $this->state(fn (): array => [
            'status' => EditorialPublication::PUBLISHED,
            'published_at' => now()->subDay(),
        ]);
    }

    public function withCategory(?Category $category = null): static
    {
        return $this->state(fn (): array => [
            'category_id' => ($category ?? Category::factory()->create())->id,
        ]);
    }
}