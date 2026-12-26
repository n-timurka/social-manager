<?php

namespace Database\Factories;

use App\Models\Feed;
use Illuminate\Database\Eloquent\Factories\Factory;

/**
 * @extends Factory<Feed>
 */
class FeedFactory extends Factory
{
    /**
     * Define the model's default state.
     *
     * @return array<string, mixed>
     */
    public function definition(): array
    {
        $domain = fake()->unique()->domainName();
        $slug = fake()->unique()->slug(2);

        return [
            'url' => 'https://'.$domain.'/'.$slug.'/feed',
            'website_url' => 'https://'.$domain,
            'title' => fake()->company().' Blog',
            'description' => fake()->sentence(),
            'type' => fake()->randomElement(['rss', 'atom']),
            'image_url' => fake()->imageUrl(),
            'synced_at' => now(),
        ];
    }

    /**
     * Indicate that the feed is an Atom feed.
     */
    public function atom(): static
    {
        return $this->state(fn (array $attributes): array => [
            'type' => 'atom',
        ]);
    }

    /**
     * Indicate that the feed has not been synced yet.
     */
    public function unsynced(): static
    {
        return $this->state(fn (array $attributes): array => [
            'synced_at' => null,
        ]);
    }
}
