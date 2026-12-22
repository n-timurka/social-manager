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

        return [
            'youtube_id' => $youtubeId,
            'url' => 'https://www.youtube.com/channel/'.$youtubeId,
            'title' => fake()->company(),
            'description' => fake()->sentence(),
            'thumbnail_url' => 'https://i.ytimg.com/vi/'.fake()->regexify('[A-Za-z0-9_-]{11}').'/hqdefault.jpg',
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
