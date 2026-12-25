<?php

namespace Database\Factories;

use App\Models\Release;
use App\Models\Repository;
use Illuminate\Database\Eloquent\Factories\Factory;

/**
 * @extends Factory<Release>
 */
class ReleaseFactory extends Factory
{
    /**
     * Define the model's default state.
     *
     * @return array<string, mixed>
     */
    public function definition(): array
    {
        $tag = 'v'.fake()->numberBetween(1, 10).'.'.fake()->numberBetween(0, 20).'.'.fake()->numberBetween(0, 20);

        return [
            'repository_id' => Repository::factory(),
            'github_id' => fake()->unique()->numberBetween(1, 2000000000),
            'tag_name' => $tag,
            'name' => 'Release '.$tag,
            'url' => 'https://github.com/laravel/framework/releases/tag/'.$tag,
            'body' => fake()->paragraph(),
            'author_login' => fake()->userName(),
            'author_avatar_url' => 'https://avatars.githubusercontent.com/u/'.fake()->numberBetween(1, 100000).'?v=4',
            'is_prerelease' => false,
            'is_draft' => false,
            'assets_count' => fake()->numberBetween(0, 5),
            'published_at' => now()->subDays(fake()->numberBetween(1, 365)),
            'synced_at' => now(),
        ];
    }

    /**
     * Indicate that the release is a prerelease.
     */
    public function prerelease(): static
    {
        return $this->state(fn (array $attributes): array => [
            'is_prerelease' => true,
        ]);
    }

    /**
     * Indicate that the release is a draft.
     */
    public function draft(): static
    {
        return $this->state(fn (array $attributes): array => [
            'is_draft' => true,
        ]);
    }

    /**
     * Indicate that the release has not been synced from GitHub yet.
     */
    public function unsynced(): static
    {
        return $this->state(fn (array $attributes): array => [
            'synced_at' => null,
        ]);
    }
}
