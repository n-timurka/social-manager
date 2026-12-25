<?php

namespace Tests\Feature\Repositories;

use App\Models\Repository;
use App\Models\User;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Http\Client\Request;
use Illuminate\Support\Facades\Http;
use PHPUnit\Framework\Attributes\DataProvider;
use Tests\TestCase;

class RepositoryStoreTest extends TestCase
{
    use RefreshDatabase;

    public function test_guests_are_redirected_to_the_login_page(): void
    {
        $response = $this->post(route('repos.store'), [
            'name' => 'laravel/framework',
        ]);

        $response->assertRedirect(route('login'));
    }

    /**
     * @return array<string, array{array<string, mixed>, string}>
     */
    public static function invalidPayloads(): array
    {
        return [
            'missing name' => [
                [],
                'The name field is required.',
            ],
            'name is not a string' => [
                ['name' => ['laravel/framework']],
                'The name field must be a string.',
            ],
            'name is too long' => [
                ['name' => str_repeat('a', 256)],
                'The name field must not be greater than 255 characters.',
            ],
        ];
    }

    /**
     * @param  array<string, mixed>  $payload
     */
    #[DataProvider('invalidPayloads')]
    public function test_store_rejects_an_invalid_payload(array $payload, string $message): void
    {
        $user = User::factory()->create();
        Http::preventStrayRequests();

        $response = $this->actingAs($user)
            ->from(route('repos.index'))
            ->post(route('repos.store'), $payload);

        $response->assertRedirect(route('repos.index'));
        $response->assertSessionHasErrors(['name' => $message]);
        $this->assertDatabaseCount('repositories', 0);
        $this->assertDatabaseCount('repository_user', 0);
        Http::assertNothingSent();
    }

    public function test_store_creates_a_repository_from_github_and_connects_it_to_the_user(): void
    {
        $this->freezeTime();
        config()->set('services.github.token', null);
        Http::preventStrayRequests();
        Http::fake([
            'https://api.github.com/repos/laravel/framework' => Http::response($this->repositoryResponse()),
        ]);
        $user = User::factory()->create();

        $response = $this->actingAs($user)
            ->from(route('repos.index'))
            ->post(route('repos.store'), [
                'name' => 'laravel/framework',
            ]);

        $response->assertRedirect(route('repos.index'));
        $response->assertSessionHasNoErrors();
        $response->assertInertiaFlash('toast', [
            'type' => 'success',
            'message' => 'Repository added.',
        ]);

        $repository = Repository::query()->where('name', 'laravel/framework')->first();

        $this->assertNotNull($repository);
        $this->assertSame(123456, $repository->github_id);
        $this->assertSame('https://github.com/laravel/framework', $repository->url);
        $this->assertSame('The Laravel Framework.', $repository->description);
        $this->assertSame('PHP', $repository->language);
        $this->assertSame('MIT', $repository->license);
        $this->assertSame('master', $repository->default_branch);
        $this->assertSame(['laravel', 'php'], $repository->topics);
        $this->assertSame('https://avatars.githubusercontent.com/u/958072?v=4', $repository->avatar_url);
        $this->assertSame('https://laravel.com', $repository->homepage);
        $this->assertFalse($repository->is_archived);
        $this->assertSame(30000, $repository->stars_count);
        $this->assertSame(10000, $repository->forks_count);
        $this->assertSame(50, $repository->issues_count);
        $this->assertSame(30000, $repository->watchers_count);
        $this->assertSame('2026-01-15T10:00:00+00:00', $repository->pushed_at?->toIso8601String());
        $this->assertSame('2011-06-08T00:00:00+00:00', $repository->github_created_at?->toIso8601String());
        $this->assertSame(now()->toIso8601String(), $repository->synced_at?->toIso8601String());
        $this->assertDatabaseCount('repositories', 1);
        $this->assertDatabaseHas('repository_user', [
            'repository_id' => $repository->id,
            'user_id' => $user->id,
        ]);

        Http::assertSent(fn (Request $request): bool => $request->url() === 'https://api.github.com/repos/laravel/framework'
            && $request->hasHeader('X-GitHub-Api-Version', '2022-11-28')
            && ! $request->hasHeader('Authorization'));
    }

    public function test_store_reuses_an_existing_repository_without_calling_github(): void
    {
        config()->set('services.github.token', null);
        Http::preventStrayRequests();
        $user = User::factory()->create();
        $otherUser = User::factory()->create();
        $existingRepository = Repository::factory()->create([
            'name' => 'laravel/framework',
            'url' => 'https://github.com/laravel/framework',
        ]);
        $otherUser->repositories()->attach($existingRepository);

        $response = $this->actingAs($user)
            ->from(route('repos.index'))
            ->post(route('repos.store'), [
                'name' => 'laravel/framework',
            ]);

        $response->assertRedirect(route('repos.index'));
        $response->assertSessionHasNoErrors();
        $this->assertDatabaseCount('repositories', 1);
        $this->assertDatabaseCount('repository_user', 2);
        $this->assertDatabaseHas('repository_user', [
            'repository_id' => $existingRepository->id,
            'user_id' => $user->id,
        ]);
        $this->assertDatabaseHas('repository_user', [
            'repository_id' => $existingRepository->id,
            'user_id' => $otherUser->id,
        ]);
        Http::assertNothingSent();
    }

    public function test_store_does_not_duplicate_an_existing_connection(): void
    {
        Http::preventStrayRequests();
        $user = User::factory()->create();
        $repository = Repository::factory()->create(['name' => 'laravel/framework']);
        $user->repositories()->attach($repository);

        $response = $this->actingAs($user)
            ->from(route('repos.index'))
            ->post(route('repos.store'), [
                'name' => $repository->name,
            ]);

        $response->assertRedirect(route('repos.index'));
        $response->assertSessionHasNoErrors();
        $this->assertDatabaseCount('repositories', 1);
        $this->assertDatabaseCount('repository_user', 1);
    }

    public function test_store_returns_an_error_when_the_repository_is_not_found(): void
    {
        config()->set('services.github.token', null);
        Http::preventStrayRequests();
        Http::fake([
            'https://api.github.com/repos/laravel/missing' => Http::response(['message' => 'Not Found'], 404),
        ]);
        $user = User::factory()->create();

        $response = $this->actingAs($user)
            ->from(route('repos.index'))
            ->post(route('repos.store'), [
                'name' => 'laravel/missing',
            ]);

        $response->assertRedirect(route('repos.index'));
        $response->assertSessionHasErrors([
            'name' => 'That GitHub repository could not be found.',
        ]);
        $this->assertDatabaseCount('repositories', 0);
        $this->assertDatabaseCount('repository_user', 0);
    }

    public function test_store_returns_an_error_when_the_github_request_fails(): void
    {
        config()->set('services.github.token', null);
        Http::preventStrayRequests();
        Http::fake([
            'https://api.github.com/repos/laravel/framework' => Http::response(['message' => 'API rate limit exceeded'], 403),
        ]);
        $user = User::factory()->create();

        $response = $this->actingAs($user)
            ->from(route('repos.index'))
            ->post(route('repos.store'), [
                'name' => 'laravel/framework',
            ]);

        $response->assertRedirect(route('repos.index'));
        $response->assertSessionHasErrors([
            'name' => 'Unable to reach GitHub. Please try again later.',
        ]);
        $this->assertDatabaseCount('repositories', 0);
        $this->assertDatabaseCount('repository_user', 0);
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
}
