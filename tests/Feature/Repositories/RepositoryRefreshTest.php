<?php

namespace Tests\Feature\Repositories;

use App\Models\Release;
use App\Models\Repository;
use App\Models\User;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Http\Client\Request;
use Illuminate\Support\Facades\Http;
use PHPUnit\Framework\Attributes\DataProvider;
use Tests\TestCase;

class RepositoryRefreshTest extends TestCase
{
    use RefreshDatabase;

    /**
     * @return array<string, array{string}>
     */
    public static function refreshRoutes(): array
    {
        return [
            'refresh data' => ['repos.refresh-data'],
            'refresh releases' => ['repos.refresh-releases'],
        ];
    }

    #[DataProvider('refreshRoutes')]
    public function test_guests_are_redirected_to_the_login_page(string $routeName): void
    {
        $repository = Repository::factory()->create(['name' => 'laravel/framework']);

        $response = $this->post(route($routeName, $repository));

        $response->assertRedirect(route('login'));
    }

    #[DataProvider('refreshRoutes')]
    public function test_users_cannot_refresh_a_repository_they_have_not_added(string $routeName): void
    {
        config()->set('services.github.token', null);
        Http::preventStrayRequests();
        $user = User::factory()->create();
        $otherUser = User::factory()->create();
        $repository = Repository::factory()->create(['name' => 'laravel/framework']);
        $otherUser->repositories()->attach($repository);

        $response = $this->actingAs($user)
            ->from(route('repos.index'))
            ->post(route($routeName, $repository));

        $response->assertNotFound();
        Http::assertNothingSent();
    }

    public function test_refresh_data_updates_only_the_repository_details_from_github(): void
    {
        $this->freezeTime();
        config()->set('services.github.token', null);
        Http::preventStrayRequests();
        Http::fake([
            'https://api.github.com/repos/laravel/framework' => Http::response($this->repositoryResponse()),
        ]);
        $user = User::factory()->create();
        $repository = Repository::factory()->create([
            'name' => 'laravel/framework',
            'description' => 'Old description.',
            'stars_count' => 1,
            'synced_at' => now()->subDays(5),
        ]);
        $user->repositories()->attach($repository);
        $existingRelease = Release::factory()->for($repository)->create([
            'tag_name' => 'v11.0.0',
            'synced_at' => now()->subDays(5),
        ]);
        $originalReleaseSyncedAt = $existingRelease->synced_at?->toIso8601String();

        $response = $this->actingAs($user)
            ->from(route('repos.show', $repository))
            ->post(route('repos.refresh-data', $repository));

        $response->assertRedirect(route('repos.show', $repository));
        $response->assertInertiaFlash('toast', [
            'type' => 'success',
            'message' => 'Repository data refreshed.',
        ]);

        $repository->refresh();
        $this->assertSame('The Laravel Framework.', $repository->description);
        $this->assertSame('PHP', $repository->language);
        $this->assertSame('MIT', $repository->license);
        $this->assertSame('master', $repository->default_branch);
        $this->assertSame(['laravel', 'php'], $repository->topics);
        $this->assertSame('https://avatars.githubusercontent.com/u/958072?v=4', $repository->avatar_url);
        $this->assertSame('https://laravel.com', $repository->homepage);
        $this->assertSame(30000, $repository->stars_count);
        $this->assertSame(10000, $repository->forks_count);
        $this->assertSame(50, $repository->issues_count);
        $this->assertSame(30000, $repository->watchers_count);
        $this->assertSame('2026-01-15T10:00:00+00:00', $repository->pushed_at?->toIso8601String());
        $this->assertSame('2011-06-08T00:00:00+00:00', $repository->github_created_at?->toIso8601String());
        $this->assertSame(now()->toIso8601String(), $repository->synced_at?->toIso8601String());
        $this->assertDatabaseCount('repositories', 1);
        $this->assertDatabaseCount('releases', 1);
        $this->assertSame($originalReleaseSyncedAt, $existingRelease->fresh()->synced_at?->toIso8601String());
        Http::assertSent(fn (Request $request): bool => $request->url() === 'https://api.github.com/repos/laravel/framework');
    }

    public function test_refresh_data_returns_an_error_when_the_repository_is_not_found(): void
    {
        config()->set('services.github.token', null);
        Http::preventStrayRequests();
        Http::fake([
            'https://api.github.com/repos/laravel/framework' => Http::response(['message' => 'Not Found'], 404),
        ]);
        $user = User::factory()->create();
        $repository = Repository::factory()->create([
            'name' => 'laravel/framework',
            'description' => 'Old description.',
        ]);
        $user->repositories()->attach($repository);

        $response = $this->actingAs($user)
            ->from(route('repos.show', $repository))
            ->post(route('repos.refresh-data', $repository));

        $response->assertRedirect(route('repos.show', $repository));
        $response->assertInertiaFlash('toast', [
            'type' => 'error',
            'message' => 'That GitHub repository could not be found.',
        ]);
        $this->assertSame('Old description.', $repository->fresh()->description);
    }

    public function test_refresh_data_returns_an_error_when_the_github_request_fails(): void
    {
        config()->set('services.github.token', null);
        Http::preventStrayRequests();
        Http::fake([
            'https://api.github.com/repos/laravel/framework' => Http::response(['message' => 'API rate limit exceeded'], 403),
        ]);
        $user = User::factory()->create();
        $repository = Repository::factory()->create(['name' => 'laravel/framework']);
        $user->repositories()->attach($repository);

        $response = $this->actingAs($user)
            ->from(route('repos.show', $repository))
            ->post(route('repos.refresh-data', $repository));

        $response->assertRedirect(route('repos.show', $repository));
        $response->assertInertiaFlash('toast', [
            'type' => 'error',
            'message' => 'Unable to reach GitHub. Please try again later.',
        ]);
    }

    public function test_refresh_releases_upserts_the_releases_from_github(): void
    {
        $this->freezeTime();
        config()->set('services.github.token', null);
        Http::preventStrayRequests();
        Http::fake([
            'https://api.github.com/repos/laravel/framework/releases*' => Http::response([
                $this->releaseResponse(1002, 'v12.0.0', [
                    'name' => 'Laravel 12',
                    'published_at' => '2026-01-15T10:00:00Z',
                ]),
                $this->releaseResponse(1001, 'v11.0.0', [
                    'name' => 'Laravel 11 updated',
                    'prerelease' => true,
                    'published_at' => '2025-03-12T10:00:00Z',
                ]),
            ]),
        ]);
        $user = User::factory()->create();
        $repository = Repository::factory()->create([
            'name' => 'laravel/framework',
            'stars_count' => 1,
        ]);
        $user->repositories()->attach($repository);
        $existingRelease = Release::factory()->for($repository)->create([
            'github_id' => 1001,
            'tag_name' => 'v11.0.0',
            'name' => 'Laravel 11',
            'synced_at' => now()->subDays(5),
        ]);
        $otherRepository = Repository::factory()->create(['name' => 'other/repository']);
        $otherRelease = Release::factory()->for($otherRepository)->create([
            'tag_name' => 'v9.0.0',
            'synced_at' => now()->subDays(5),
        ]);

        $response = $this->actingAs($user)
            ->from(route('repos.show', $repository))
            ->post(route('repos.refresh-releases', $repository));

        $response->assertRedirect(route('repos.show', $repository));
        $response->assertInertiaFlash('toast', [
            'type' => 'success',
            'message' => 'Releases refreshed.',
        ]);

        $this->assertDatabaseCount('releases', 3);
        $newRelease = Release::query()->where('github_id', 1002)->first();
        $this->assertNotNull($newRelease);
        $this->assertSame($repository->id, $newRelease->repository_id);
        $this->assertSame('v12.0.0', $newRelease->tag_name);
        $this->assertSame('Laravel 12', $newRelease->name);
        $this->assertSame('https://github.com/laravel/framework/releases/tag/v12.0.0', $newRelease->url);
        $this->assertSame("Release notes for v12.0.0.\nMore details.", $newRelease->body);
        $this->assertSame('taylorotwell', $newRelease->author_login);
        $this->assertSame('https://avatars.githubusercontent.com/u/463230?v=4', $newRelease->author_avatar_url);
        $this->assertFalse($newRelease->is_prerelease);
        $this->assertFalse($newRelease->is_draft);
        $this->assertSame(2, $newRelease->assets_count);
        $this->assertSame('2026-01-15T10:00:00+00:00', $newRelease->published_at?->toIso8601String());
        $this->assertSame(now()->toIso8601String(), $newRelease->synced_at?->toIso8601String());

        $existingRelease->refresh();
        $this->assertSame('v11.0.0', $existingRelease->tag_name);
        $this->assertSame('Laravel 11 updated', $existingRelease->name);
        $this->assertTrue($existingRelease->is_prerelease);
        $this->assertSame('2025-03-12T10:00:00+00:00', $existingRelease->published_at?->toIso8601String());
        $this->assertSame(now()->toIso8601String(), $existingRelease->synced_at?->toIso8601String());
        $this->assertSame('v9.0.0', $otherRelease->fresh()->tag_name);
        $this->assertSame(1, $repository->fresh()->stars_count);
        Http::assertSent(fn (Request $request): bool => str_starts_with($request->url(), 'https://api.github.com/repos/laravel/framework/releases?')
            && $request['per_page'] === 30);
    }

    public function test_refresh_releases_returns_an_error_when_the_github_request_fails(): void
    {
        config()->set('services.github.token', null);
        Http::preventStrayRequests();
        Http::fake([
            'https://api.github.com/repos/laravel/framework/releases*' => Http::response(['message' => 'API rate limit exceeded'], 403),
        ]);
        $user = User::factory()->create();
        $repository = Repository::factory()->create(['name' => 'laravel/framework']);
        $user->repositories()->attach($repository);

        $response = $this->actingAs($user)
            ->from(route('repos.show', $repository))
            ->post(route('repos.refresh-releases', $repository));

        $response->assertRedirect(route('repos.show', $repository));
        $response->assertInertiaFlash('toast', [
            'type' => 'error',
            'message' => 'Unable to reach GitHub. Please try again later.',
        ]);
        $this->assertDatabaseCount('releases', 0);
    }

    /**
     * @return array<string, mixed>
     */
    private function repositoryResponse(): array
    {
        return [
            'id' => 123456,
            'full_name' => 'laravel/framework',
            'html_url' => 'https://github.com/laravel/framework',
            'description' => 'The Laravel Framework.',
            'language' => 'PHP',
            'license' => ['spdx_id' => 'MIT', 'name' => 'MIT License'],
            'default_branch' => 'master',
            'topics' => ['laravel', 'php'],
            'owner' => ['avatar_url' => 'https://avatars.githubusercontent.com/u/958072?v=4'],
            'homepage' => 'https://laravel.com',
            'archived' => false,
            'stargazers_count' => 30000,
            'forks_count' => 10000,
            'open_issues_count' => 50,
            'watchers_count' => 30000,
            'pushed_at' => '2026-01-15T10:00:00Z',
            'created_at' => '2011-06-08T00:00:00Z',
        ];
    }

    /**
     * @param  array<string, mixed>  $overrides
     * @return array<string, mixed>
     */
    private function releaseResponse(int $id, string $tag, array $overrides = []): array
    {
        return array_replace([
            'id' => $id,
            'tag_name' => $tag,
            'name' => 'Release '.$tag,
            'html_url' => 'https://github.com/laravel/framework/releases/tag/'.$tag,
            'body' => "Release notes for {$tag}.\nMore details.",
            'author' => [
                'login' => 'taylorotwell',
                'avatar_url' => 'https://avatars.githubusercontent.com/u/463230?v=4',
            ],
            'prerelease' => false,
            'draft' => false,
            'assets' => [
                ['name' => 'source.zip'],
                ['name' => 'checksums.txt'],
            ],
            'published_at' => '2026-01-15T10:00:00Z',
        ], $overrides);
    }
}
