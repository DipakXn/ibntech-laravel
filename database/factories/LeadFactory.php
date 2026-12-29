<?php

namespace Database\Factories;

use App\Models\Lead;
use Illuminate\Database\Eloquent\Factories\Factory;

/**
 * @extends Factory<Lead>
 */
class LeadFactory extends Factory
{
    protected $model = Lead::class;

    public function definition(): array
    {
        return [
            'name' => fake()->name(),
            'email' => fake()->unique()->safeEmail(),
            'phone' => fake()->optional()->e164PhoneNumber(),
            'company' => fake()->optional()->company(),
            'form_name' => 'contact',
            'status' => Lead::STATUS_NEW,
            'message' => fake()->optional()->sentence(),
            'payload' => null,
        ];
    }

    public function spam(): static
    {
        return $this->state(fn (): array => [
            'status' => Lead::STATUS_SPAM,
        ]);
    }
}