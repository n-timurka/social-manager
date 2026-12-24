<?php

namespace Database\Factories;

use App\Models\Channel;
use Illuminate\Database\Eloquent\Factories\Factory;

/**
 * @extends Factory<Channel>
 */
class ChannelFactory extends Factory
{
    /**
     * Define the model's default state.
     *
     * @return array<string, mixed>
     */
    public function definition(): array
    {
        $youtubeId = 'UC'.fake()->unique()->regexify('[A-Za-z0-9_-]{22}');
        $handle = fake()->unique()->userName();

        return [
            'youtube_id' => $youtubeId,
            'url' => 'https://www.youtube.com/channel/'.$youtubeId,
            'title' => fake()->company(),
            'description' => fake()->sentence(),
            'custom_url' => '@'.$handle,
            'thumbnail_url' => 'https://i.ytimg.com/vi/'.fake()->regexify('[A-Za-z0-9_-]{11}').'/hqdefault.jpg',
            'banner_url' => 'https://yt3.googleusercontent.com/'.fake()->regexify('[A-Za-z0-9_-]{20}'),
            'published_at' => now()->subYears(fake()->numberBetween(1, 10)),
            'video_count' => fake()->numberBetween(10, 500),
            'view_count' => fake()->numberBetween(1000, 5000000),
            'subscribers_count' => fake()->numberBetween(100, 1000000),
            'comment_count' => fake()->numberBetween(0, 10000),
            'synced_at' => now(),
        ];
    }

    /**
     * Indicate that the channel has not been synced from YouTube yet.
     */
    public function unsynced(): static
    {
        return $this->state(fn (array $attributes): array => [
            'synced_at' => null,
        ]);
    }
}
