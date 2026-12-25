<?php

namespace Tests\Feature\Repositories;

use App\Models\User;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Http\Client\Request;
use Illuminate\Support\Facades\Http;
use PHPUnit\Framework\Attributes\DataProvider;
use Tests\TestCase;

class RepositorySearchTest extends TestCase
{
    use RefreshDatabase;

    public function test_guests_are_redirected_to_the_login_page(): void
    {
        $response = $this->get(route('repos.search', ['query' => 'laravel']));

        $response->assertRedirect(route('login'));
    }

    /**
     * @return array<string, array{array<string, mixed>, string}>
     */
    public static function invalidQueries(): array
    {
        return [
            'missing query' => [
                [],
                'The query field is required.',
            ],
            'query is not a string' => [
                ['query' => ['laravel']],
                'The query field must be a string.',
            ],
            'query is too long' => [
                ['query' => str_repeat('a', 256)],
                'The query field must not be greater than 255 characters.',
            ],
        ];
    }

    /**
     * @param  array<string, mixed>  $payload
     */
    #[DataProvider('invalidQueries')]
    public function test_search_rejects_an_invalid_query(array $payload, string $message): void
    {
        $user = User::factory()->create();
        Http::preventStrayRequests();

        $response = $this->actingAs($user)->getJson(route('repos.search', $payload));

        $response->assertUnprocessable();
        $response->assertJsonValidationErrors(['query' => $message]);
        Http::assertNothingSent();
    }

    public function test_search_returns_repository_previews_from_github(): void
    {
        config()->set('services.github.token', null);
        Http::preventStrayRequests();
        Http::fake([
            'https://api.github.com/search/repositories*' => Http::response([
                'items' => [
                    $this->repositoryResponse(),
                ],
            ]),
        ]);
        $user = User::factory()->create();

        $response = $this->actingAs($user)->getJson(route('repos.search', ['query' => 'laravel']));

        $response->assertOk();
        $response->assertExactJson([
            'repositories' => [
                $this->repositoryPayload(),
            ],
        ]);
        Http::assertSent(fn (Request $request): bool => str_starts_with($request->url(), 'https://api.github.com/search/repositories?')
            && $request['q'] === 'laravel'
            && $request['per_page'] === 10
            && $request->hasHeader('X-GitHub-Api-Version', '2022-11-28'));
    }

    public function test_search_fetches_the_exact_repository_for_a_github_url(): void
    {
        config()->set('services.github.token', null);
        Http::preventStrayRequests();
        Http::fake([
            'https://api.github.com/repos/laravel/framework' => Http::response($this->repositoryResponse()),
        ]);
        $user = User::factory()->create();

        $response = $this->actingAs($user)->getJson(route('repos.search', [
            'query' => 'https://github.com/laravel/framework',
        ]));

        $response->assertOk();
        $response->assertJsonCount(1, 'repositories');
        $response->assertJsonPath('repositories.0.name', 'laravel/framework');
        Http::assertSent(fn (Request $request): bool => $request->url() === 'https://api.github.com/repos/laravel/framework');
    }

    public function test_search_returns_502_when_github_request_fails(): void
    {
        config()->set('services.github.token', null);
        Http::preventStrayRequests();
        Http::fake([
            'https://api.github.com/search/repositories*' => Http::response(['message' => 'API rate limit exceeded'], 403),
        ]);
        $user = User::factory()->create();

        $response = $this->actingAs($user)->getJson(route('repos.search', ['query' => 'laravel']));

        $response->assertStatus(502);
        $response->assertExactJson([
            'message' => 'Unable to reach GitHub. Please try again later.',
        ]);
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
     * @return array<string, mixed>
     */
    private function repositoryPayload(): array
    {
        return [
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
        ];
    }
}
