<?php

namespace Tests\Feature\Repositories;

use App\Models\Release;
use App\Models\Repository;
use App\Models\User;
use Illuminate\Database\Eloquent\Factories\Sequence;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Inertia\Testing\AssertableInertia as Assert;
use Tests\TestCase;

class RepositoryShowTest extends TestCase
{
    use RefreshDatabase;

    public function test_guests_are_redirected_to_the_login_page(): void
    {
        $repository = Repository::factory()->create(['name' => 'laravel/framework']);

        $response = $this->get(route('repos.show', $repository));

        $response->assertRedirect(route('login'));
    }

    public function test_users_can_view_their_repository_with_its_releases(): void
    {
        $user = User::factory()->create();
        $repository = Repository::factory()->create([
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
        $release = Release::factory()->for($repository)->create([
            'tag_name' => 'v12.0.0',
            'name' => 'Laravel 12',
            'url' => 'https://github.com/laravel/framework/releases/tag/v12.0.0',
            'body' => "Release notes.\nHighlights.",
            'author_login' => 'taylorotwell',
            'author_avatar_url' => 'https://avatars.githubusercontent.com/u/463230?v=4',
            'is_prerelease' => false,
            'is_draft' => false,
            'assets_count' => 2,
            'published_at' => '2026-01-15T10:00:00+00:00',
        ]);
        $user->repositories()->attach($repository);

        $response = $this->actingAs($user)->get(route('repos.show', $repository));

        $response->assertOk();
        $response->assertInertia(fn (Assert $page) => $page
            ->component('repos/Show')
            ->where('repository.id', $repository->id)
            ->where('repository.github_id', $repository->github_id)
            ->where('repository.name', 'laravel/framework')
            ->where('repository.url', 'https://github.com/laravel/framework')
            ->where('repository.description', 'The Laravel Framework.')
            ->where('repository.language', 'PHP')
            ->where('repository.license', 'MIT')
            ->where('repository.default_branch', 'master')
            ->where('repository.topics', ['laravel', 'php'])
            ->where('repository.avatar_url', 'https://avatars.githubusercontent.com/u/958072?v=4')
            ->where('repository.homepage', 'https://laravel.com')
            ->where('repository.is_archived', false)
            ->where('repository.stars_count', 30000)
            ->where('repository.forks_count', 10000)
            ->where('repository.issues_count', 50)
            ->where('repository.watchers_count', 30000)
            ->where('repository.pushed_at', '2026-01-15T10:00:00+00:00')
            ->where('repository.github_created_at', '2011-06-08T00:00:00+00:00')
            ->where('repository.releases_count', 1)
            ->has('releases.data', 1)
            ->where('releases.data.0.id', $release->id)
            ->where('releases.data.0.github_id', $release->github_id)
            ->where('releases.data.0.tag_name', 'v12.0.0')
            ->where('releases.data.0.name', 'Laravel 12')
            ->where('releases.data.0.url', 'https://github.com/laravel/framework/releases/tag/v12.0.0')
            ->where('releases.data.0.body', "Release notes.\nHighlights.")
            ->where('releases.data.0.author_login', 'taylorotwell')
            ->where('releases.data.0.author_avatar_url', 'https://avatars.githubusercontent.com/u/463230?v=4')
            ->where('releases.data.0.is_prerelease', false)
            ->where('releases.data.0.is_draft', false)
            ->where('releases.data.0.assets_count', 2)
            ->where('releases.data.0.published_at', '2026-01-15T10:00:00+00:00')
            ->where('releases.data.0.synced_at', $release->synced_at?->toIso8601String())
            ->where('filters.search', '')
        );
    }

    public function test_repository_page_route_uses_the_name_instead_of_the_internal_id(): void
    {
        $user = User::factory()->create();
        $repository = Repository::factory()->create(['name' => 'laravel/framework']);
        $user->repositories()->attach($repository);

        $this->actingAs($user)
            ->get('/repos/'.$repository->name)
            ->assertOk();

        $this->actingAs($user)
            ->get('/repos/'.$repository->id)
            ->assertNotFound();
    }

    public function test_users_cannot_view_a_repository_they_have_not_added(): void
    {
        $user = User::factory()->create();
        $otherUser = User::factory()->create();
        $repository = Repository::factory()->create(['name' => 'laravel/framework']);
        $otherUser->repositories()->attach($repository);

        $response = $this->actingAs($user)->get(route('repos.show', $repository));

        $response->assertNotFound();
    }

    public function test_releases_are_paginated_in_newest_first_order(): void
    {
        $user = User::factory()->create();
        $repository = Repository::factory()->create(['name' => 'laravel/framework']);
        $releases = Release::factory()
            ->count(15)
            ->for($repository)
            ->sequence(fn (Sequence $sequence): array => [
                'tag_name' => sprintf('v1.0.%02d', $sequence->index + 1),
                'published_at' => now()->subDays($sequence->index),
            ])
            ->create();
        $user->repositories()->attach($repository);

        $firstPage = $this->actingAs($user)->get(route('repos.show', $repository));

        $firstPage->assertOk();
        $firstPage->assertInertia(fn (Assert $page) => $page
            ->component('repos/Show')
            ->has('releases.data', 10)
            ->where('releases.current_page', 1)
            ->where('releases.last_page', 2)
            ->where('releases.total', 15)
            ->where('releases.data.0.id', $releases->first()->id)
            ->where('releases.data.9.id', $releases->get(9)->id)
        );

        $secondPage = $this->actingAs($user)->get(route('repos.show', [
            'repository' => $repository->name,
            'page' => 2,
        ]));

        $secondPage->assertOk();
        $secondPage->assertInertia(fn (Assert $page) => $page
            ->component('repos/Show')
            ->has('releases.data', 5)
            ->where('releases.current_page', 2)
            ->where('releases.data.0.id', $releases->get(10)->id)
            ->where('releases.data.4.id', $releases->get(14)->id)
        );
    }

    public function test_users_can_search_releases_by_tag_name_or_body(): void
    {
        $user = User::factory()->create();
        $repository = Repository::factory()->create(['name' => 'laravel/framework']);
        $matchingTag = Release::factory()->for($repository)->create([
            'tag_name' => 'v2.0.0-laravel',
            'name' => 'Major release',
            'body' => 'General improvements.',
            'published_at' => now()->subDay(),
        ]);
        $matchingName = Release::factory()->for($repository)->create([
            'tag_name' => 'v1.9.0',
            'name' => 'Laravel update',
            'body' => 'Bug fixes.',
            'published_at' => now()->subDays(2),
        ]);
        $matchingBody = Release::factory()->for($repository)->create([
            'tag_name' => 'v1.8.0',
            'name' => 'Maintenance',
            'body' => 'Includes Laravel compatibility fixes.',
            'published_at' => now()->subDays(3),
        ]);
        Release::factory()->for($repository)->create([
            'tag_name' => 'v1.7.0',
            'name' => 'Other',
            'body' => 'Unrelated notes.',
            'published_at' => now()->subDays(4),
        ]);
        $user->repositories()->attach($repository);

        $response = $this->actingAs($user)->get(route('repos.show', [
            'repository' => $repository->name,
            'search' => 'Laravel',
        ]));

        $response->assertOk();
        $response->assertInertia(fn (Assert $page) => $page
            ->component('repos/Show')
            ->has('releases.data', 3)
            ->where('releases.data.0.id', $matchingTag->id)
            ->where('releases.data.1.id', $matchingName->id)
            ->where('releases.data.2.id', $matchingBody->id)
            ->where('filters.search', 'Laravel')
        );
    }
}
