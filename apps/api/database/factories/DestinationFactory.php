<?php

namespace Database\Factories;

use App\Models\Airport;
use App\Models\Destination;
use Illuminate\Database\Eloquent\Factories\Factory;
use Illuminate\Support\Str;

/** @extends Factory<Destination> */
class DestinationFactory extends Factory
{
    /** @return array<string, mixed> */
    public function definition(): array
    {
        $name = fake()->unique()->city();

        return [
            'airport_id' => Airport::factory(),
            'city_id' => null,
            'slug' => Str::slug($name).'-'.fake()->unique()->numberBetween(1, 99999),
            'name' => $name,
            'summary' => fake()->sentence(12),
            'hero_media_id' => null,
            'seo_title' => null,
            'seo_description' => null,
            'published' => false,
            'featured_order' => 0,
        ];
    }

    public function published(): static
    {
        return $this->state(fn (array $attributes): array => ['published' => true]);
    }
}
