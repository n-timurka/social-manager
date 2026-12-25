<?php

namespace Database\Factories;

use App\Models\Repository;
use Illuminate\Database\Eloquent\Factories\Factory;

/**
 * @extends Factory<Repository>
 */
class RepositoryFactory extends Factory
{
    /**
     * Define the model's default state.
     *
     * @return array<string, mixed>
     */
    public function definition(): array
    {
        $owner = fake()->unique()->userName();
        $repository = fake()->unique()->slug(2);
        $name = $owner.'/'.$repository;

        return [
            'github_id' => fake()->unique()->numberBetween(1, 2000000000),
            'name' => $name,
            'url' => 'https://github.com/'.$name,
            'description' => fake()->sentence(),
            'language' => fake()->randomElement(['PHP', 'TypeScript', 'JavaScript', 'Go', 'Python', 'Rust']),
            'license' => fake()->randomElement(['MIT', 'Apache-2.0', 'GPL-3.0', null]),
            'default_branch' => 'main',
            'topics' => [fake()->word(), fake()->word()],
            'avatar_url' => 'https://avatars.githubusercontent.com/u/'.fake()->numberBetween(1, 100000).'?v=4',
            'homepage' => fake()->optional()->url(),
            'is_archived' => false,
            'stars_count' => fake()->numberBetween(10, 100000),
            'forks_count' => fake()->numberBetween(1, 20000),
            'issues_count' => fake()->numberBetween(0, 1000),
            'watchers_count' => fake()->numberBetween(10, 100000),
            'pushed_at' => now()->subDays(fake()->numberBetween(1, 60)),
            'github_created_at' => now()->subYears(fake()->numberBetween(1, 10)),
            'synced_at' => now(),
        ];
    }

    /**
     * Indicate that the repository has not been synced from GitHub yet.
     */
    public function unsynced(): static
    {
        return $this->state(fn (array $attributes): array => [
            'synced_at' => null,
        ]);
    }
}
