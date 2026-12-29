<?php

namespace Database\Factories;

use App\Models\Category;
use Illuminate\Database\Eloquent\Factories\Factory;
use Illuminate\Support\Str;

/**
 * @extends Factory<Category>
 */
class CategoryFactory extends Factory
{
    protected $model = Category::class;

    public function definition(): array
    {
        $name = fake()->unique()->words(2, true);

        return [
            'name' => Str::title($name),
            'slug' => Str::slug($name),
            'module' => Category::MODULE_BLOG,
            'parent_id' => null,
        ];
    }

    public function forModule(string $module): static
    {
        return $this->state(fn (): array => [
            'module' => $module,
            'slug' => Str::slug(fake()->unique()->words(2, true)),
        ]);
    }
}