<?php

namespace Tests\Feature\Repositories;

use App\Models\Release;
use App\Models\Repository;
use App\Models\User;
use Illuminate\Database\Eloquent\Factories\Sequence;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Inertia\Testing\AssertableInertia as Assert;
use Tests\TestCase;

class RepositoryIndexTest extends TestCase
{
    use RefreshDatabase;

    public function test_guests_are_redirected_to_the_login_page(): void
    {
        $response = $this->get(route('repos.index'));

        $response->assertRedirect(route('login'));
    }

    public function test_users_only_see_their_own_repositories(): void
    {
        $user = User::factory()->create();
        $otherUser = User::factory()->create();
        $ownRepository = Repository::factory()->create([
            'github_id' => 123456,
            'name' => 'laravel/framework',
            'url' => 'https://github.com/laravel/framework',
            'description' => 'The Laravel Framework.',
            'language' => 'PHP',
            'license' => 'MIT',
            'default_branch' => 'master',
            'topics' => ['laravel', 'php'],
            'avatar_url' => 'https://avatars.githubusercontent.com/u/958072?v=4',
            'homepage' => 'https://laravel.com',
            'is_archived' => false,
            'stars_count' => 30000,
            'forks_count' => 10000,
            'issues_count' => 50,
            'watchers_count' => 30000,
            'pushed_at' => '2026-01-15T10:00:00+00:00',
            'github_created_at' => '2011-06-08T00:00:00+00:00',
        ]);
        $otherRepository = Repository::factory()->create(['name' => 'other/repository']);
        $user->repositories()->attach($ownRepository);
        $otherUser->repositories()->attach($otherRepository);

        $ownRepository->refresh();

        $response = $this->actingAs($user)->get(route('repos.index'));

        $response->assertOk();
        $response->assertInertia(fn (Assert $page) => $page
            ->component('repos/Index')
            ->has('repositories.data', 1)
            ->where('repositories.data.0.id', $ownRepository->id)
            ->where('repositories.data.0.github_id', 123456)
            ->where('repositories.data.0.name', 'laravel/framework')
            ->where('repositories.data.0.url', 'https://github.com/laravel/framework')
            ->where('repositories.data.0.description', 'The Laravel Framework.')
            ->where('repositories.data.0.language', 'PHP')
            ->where('repositories.data.0.license', 'MIT')
            ->where('repositories.data.0.default_branch', 'master')
            ->where('repositories.data.0.topics', ['laravel', 'php'])
            ->where('repositories.data.0.avatar_url', 'https://avatars.githubusercontent.com/u/958072?v=4')
            ->where('repositories.data.0.homepage', 'https://laravel.com')
            ->where('repositories.data.0.is_archived', false)
            ->where('repositories.data.0.stars_count', 30000)
            ->where('repositories.data.0.forks_count', 10000)
            ->where('repositories.data.0.issues_count', 50)
            ->where('repositories.data.0.watchers_count', 30000)
            ->where('repositories.data.0.pushed_at', '2026-01-15T10:00:00+00:00')
            ->where('repositories.data.0.github_created_at', '2011-06-08T00:00:00+00:00')
            ->where('repositories.data.0.synced_at', $ownRepository->synced_at?->toIso8601String())
            ->where('filters.search', '')
        );
    }

    public function test_repositories_include_their_releases_count(): void
    {
        $user = User::factory()->create();
        $otherUser = User::factory()->create();
        $repository = Repository::factory()->create(['name' => 'tracked/repository']);
        $otherRepository = Repository::factory()->create(['name' => 'other/repository']);
        Release::factory()->count(2)->for($repository)->create();
        Release::factory()->count(3)->for($otherRepository)->create();
        $user->repositories()->attach($repository);
        $otherUser->repositories()->attach($otherRepository);

        $response = $this->actingAs($user)->get(route('repos.index'));

        $response->assertOk();
        $response->assertInertia(fn (Assert $page) => $page
            ->component('repos/Index')
            ->has('repositories.data', 1)
            ->where('repositories.data.0.name', 'tracked/repository')
            ->where('repositories.data.0.releases_count', 2)
        );
    }

    public function test_users_can_search_their_repositories_by_name_description_or_language(): void
    {
        $user = User::factory()->create();
        $otherUser = User::factory()->create();
        $matchingName = Repository::factory()->create([
            'name' => 'laravel/framework',
            'description' => 'Web framework',
            'language' => 'PHP',
        ]);
        $matchingDescription = Repository::factory()->create([
            'name' => 'acme/toolkit',
            'description' => 'Laravel helpers',
            'language' => 'PHP',
        ]);
        $matchingLanguage = Repository::factory()->create([
            'name' => 'acme/runner',
            'description' => 'Command runner',
            'language' => 'Laravel',
        ]);
        $unrelated = Repository::factory()->create([
            'name' => 'acme/recipes',
            'description' => 'Cooking',
            'language' => 'Go',
        ]);
        $otherUsersMatchingRepository = Repository::factory()->create([
            'name' => 'other/laravel',
            'description' => 'Laravel packages',
            'language' => 'PHP',
        ]);
        $user->repositories()->attach([
            $matchingName->id,
            $matchingDescription->id,
            $matchingLanguage->id,
            $unrelated->id,
        ]);
        $otherUser->repositories()->attach($otherUsersMatchingRepository);

        $response = $this->actingAs($user)->get(route('repos.index', ['search' => 'Laravel']));

        $response->assertOk();
        $response->assertInertia(fn (Assert $page) => $page
            ->component('repos/Index')
            ->has('repositories.data', 3)
            ->where('repositories.data.0.name', 'acme/runner')
            ->where('repositories.data.1.name', 'acme/toolkit')
            ->where('repositories.data.2.name', 'laravel/framework')
            ->where('filters.search', 'Laravel')
        );
    }

    public function test_repositories_are_paginated(): void
    {
        $user = User::factory()->create();
        $repositories = Repository::factory()
            ->count(15)
            ->sequence(fn (Sequence $sequence): array => [
                'name' => sprintf('acme/repository-%02d', $sequence->index + 1),
            ])
            ->create();
        $user->repositories()->attach($repositories);

        $firstPage = $this->actingAs($user)->get(route('repos.index'));

        $firstPage->assertOk();
        $firstPage->assertInertia(fn (Assert $page) => $page
            ->component('repos/Index')
            ->has('repositories.data', 12)
            ->where('repositories.current_page', 1)
            ->where('repositories.last_page', 2)
            ->where('repositories.total', 15)
            ->where('repositories.data.0.name', 'acme/repository-01')
            ->where('repositories.data.11.name', 'acme/repository-12')
        );

        $secondPage = $this->actingAs($user)->get(route('repos.index', ['page' => 2]));

        $secondPage->assertOk();
        $secondPage->assertInertia(fn (Assert $page) => $page
            ->component('repos/Index')
            ->has('repositories.data', 3)
            ->where('repositories.current_page', 2)
            ->where('repositories.data.0.name', 'acme/repository-13')
            ->where('repositories.data.2.name', 'acme/repository-15')
        );
    }

    public function test_pagination_links_keep_the_search_query(): void
    {
        $user = User::factory()->create();
        $repositories = Repository::factory()
            ->count(13)
            ->sequence(fn (Sequence $sequence): array => [
                'name' => sprintf('laravel/package-%02d', $sequence->index + 1),
            ])
            ->create();
        $user->repositories()->attach($repositories);

        $response = $this->actingAs($user)->get(route('repos.index', ['search' => 'Laravel']));

        $response->assertOk();
        $response->assertInertia(fn (Assert $page) => $page
            ->component('repos/Index')
            ->where('repositories.total', 13)
            ->where(
                'repositories.next_page_url',
                route('repos.index', ['search' => 'Laravel', 'page' => 2]),
            )
        );
    }
}
