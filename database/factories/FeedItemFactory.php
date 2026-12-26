<?php

namespace Database\Factories;

use App\Models\Feed;
use App\Models\FeedItem;
use Illuminate\Database\Eloquent\Factories\Factory;

/**
 * @extends Factory<FeedItem>
 */
class FeedItemFactory extends Factory
{
    /**
     * Define the model's default state.
     *
     * @return array<string, mixed>
     */
    public function definition(): array
    {
        $title = fake()->sentence(6);
        $slug = fake()->slug(3);

        return [
            'feed_id' => Feed::factory(),
            'guid' => 'https://example.com/posts/'.fake()->unique()->uuid(),
            'title' => $title,
            'url' => 'https://example.com/posts/'.$slug,
            'summary' => fake()->paragraph(),
            'author' => fake()->name(),
            'image_url' => fake()->imageUrl(),
            'published_at' => now()->subDays(fake()->numberBetween(1, 365)),
            'synced_at' => now(),
        ];
    }

    /**
     * Indicate that the item has not been synced yet.
     */
    public function unsynced(): static
    {
        return $this->state(fn (array $attributes): array => [
            'synced_at' => null,
        ]);
    }
}
