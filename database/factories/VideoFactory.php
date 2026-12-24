<?php

namespace Database\Factories;

use App\Models\Channel;
use App\Models\Video;
use Illuminate\Database\Eloquent\Factories\Factory;

/**
 * @extends Factory<Video>
 */
class VideoFactory extends Factory
{
    /**
     * Define the model's default state.
     *
     * @return array<string, mixed>
     */
    public function definition(): array
    {
        $youtubeId = fake()->unique()->regexify('[A-Za-z0-9_-]{11}');

        return [
            'channel_id' => Channel::factory(),
            'youtube_id' => $youtubeId,
            'title' => fake()->sentence(4),
            'description' => fake()->paragraph(),
            'thumbnail_url' => 'https://i.ytimg.com/vi/'.$youtubeId.'/hqdefault.jpg',
            'duration' => 'PT4M13S',
            'tags' => [fake()->word(), fake()->word()],
            'view_count' => fake()->numberBetween(100, 1000000),
            'like_count' => fake()->numberBetween(10, 50000),
            'dislike_count' => fake()->numberBetween(0, 1000),
            'comment_count' => fake()->numberBetween(0, 5000),
            'is_short' => false,
            'is_embeddable' => true,
            'published_at' => now()->subDays(fake()->numberBetween(1, 365)),
            'synced_at' => now(),
        ];
    }

    /**
     * Indicate that the video is a YouTube Short.
     */
    public function short(): static
    {
        return $this->state(fn (array $attributes): array => [
            'duration' => 'PT45S',
            'is_short' => true,
        ]);
    }

    /**
     * Indicate that the video cannot be embedded.
     */
    public function notEmbeddable(): static
    {
        return $this->state(fn (array $attributes): array => [
            'is_embeddable' => false,
        ]);
    }

    /**
     * Indicate that the video has not been synced from YouTube yet.
     */
    public function unsynced(): static
    {
        return $this->state(fn (array $attributes): array => [
            'synced_at' => null,
        ]);
    }
}
