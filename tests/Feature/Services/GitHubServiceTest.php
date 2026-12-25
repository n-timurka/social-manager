<?php

namespace Tests\Feature\Services;

use App\Services\GitHubException;
use App\Services\GitHubService;
use Illuminate\Http\Client\Request;
use Illuminate\Support\Facades\Http;
use Tests\TestCase;

class GitHubServiceTest extends TestCase
{
    public function test_search_maps_repository_results_from_the_github_api(): void
    {
        config()->set('services.github.token', null);
        Http::preventStrayRequests();
        Http::fake([
            'https://api.github.com/search/repositories*' => Http::response([
                'items' => [
                    $this->repositoryResponse(),
                    [
                        'id' => 654321,
                        'full_name' => 'acme/toolkit',
                        'html_url' => 'https://github.com/acme/toolkit',
                        'description' => '',
                        'language' => null,
                        'license' => ['spdx_id' => 'NOASSERTION', 'name' => 'Other'],
                        'default_branch' => 'main',
                        'topics' => ['tools', ''],
                        'owner' => ['avatar_url' => 'https://avatars.githubusercontent.com/u/1?v=4'],
                        'homepage' => null,
                        'archived' => true,
                        'stargazers_count' => 12,
                        'forks_count' => 3,
                        'open_issues_count' => 1,
                        'watchers_count' => 12,
                        'pushed_at' => null,
                        'created_at' => null,
                    ],
                    [
                        'id' => 111111,
                        'full_name' => 'invalid/item',
                        'description' => 'Missing owner avatar etc is still mapped.',
                    ],
                    [
                        'full_name' => 'missing/id',
                        'description' => 'Should be skipped.',
                    ],
                ],
            ]),
        ]);

        $repositories = (new GitHubService)->search('laravel');

        $this->assertSame([
            [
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
            ],
            [
                'github_id' => 654321,
                'name' => 'acme/toolkit',
                'url' => 'https://github.com/acme/toolkit',
                'description' => null,
                'language' => null,
                'license' => null,
                'default_branch' => 'main',
                'topics' => ['tools'],
                'avatar_url' => 'https://avatars.githubusercontent.com/u/1?v=4',
                'homepage' => null,
                'is_archived' => true,
                'stars_count' => 12,
                'forks_count' => 3,
                'issues_count' => 1,
                'watchers_count' => 12,
                'pushed_at' => null,
                'github_created_at' => null,
            ],
            [
                'github_id' => 111111,
                'name' => 'invalid/item',
                'url' => 'https://github.com/invalid/item',
                'description' => 'Missing owner avatar etc is still mapped.',
                'language' => null,
                'license' => null,
                'default_branch' => null,
                'topics' => null,
                'avatar_url' => null,
                'homepage' => null,
                'is_archived' => false,
                'stars_count' => 0,
                'forks_count' => 0,
                'issues_count' => 0,
                'watchers_count' => 0,
                'pushed_at' => null,
                'github_created_at' => null,
            ],
        ], $repositories->all());

        Http::assertSent(fn (Request $request): bool => str_starts_with($request->url(), 'https://api.github.com/search/repositories?')
            && $request['q'] === 'laravel'
            && $request['per_page'] === 10
            && ! $request->hasHeader('Authorization'));
    }

    public function test_search_resolves_a_github_url_or_full_name_to_the_exact_repository(): void
    {
        config()->set('services.github.token', null);
        Http::preventStrayRequests();
        Http::fake([
            'https://api.github.com/repos/laravel/framework' => Http::response($this->repositoryResponse()),
        ]);

        $service = new GitHubService;

        $fromUrl = $service->search('https://github.com/laravel/framework');
        $fromFullName = $service->search('laravel/framework');

        $this->assertCount(1, $fromUrl);
        $this->assertSame('laravel/framework', $fromUrl->first()['name'] ?? null);
        $this->assertCount(1, $fromFullName);
        $this->assertSame('laravel/framework', $fromFullName->first()['name'] ?? null);
        Http::assertSentCount(2);
    }

    public function test_search_returns_an_empty_collection_when_the_repository_is_not_found(): void
    {
        config()->set('services.github.token', null);
        Http::preventStrayRequests();
        Http::fake([
            'https://api.github.com/repos/laravel/missing' => Http::response(['message' => 'Not Found'], 404),
        ]);

        $repositories = (new GitHubService)->search('https://github.com/laravel/missing');

        $this->assertTrue($repositories->isEmpty());
    }

    public function test_find_returns_null_for_an_invalid_repository_name(): void
    {
        Http::preventStrayRequests();

        $this->assertNull((new GitHubService)->find('not-a-repository'));
        Http::assertNothingSent();
    }

    public function test_find_sends_the_configured_token_and_headers(): void
    {
        config()->set('services.github.token', 'secret-token');
        Http::preventStrayRequests();
        Http::fake([
            'https://api.github.com/repos/laravel/framework' => Http::response($this->repositoryResponse()),
        ]);

        $repository = (new GitHubService)->find('laravel/framework');

        $this->assertNotNull($repository);
        Http::assertSent(fn (Request $request): bool => $request->url() === 'https://api.github.com/repos/laravel/framework'
            && $request->hasHeader('Authorization', 'Bearer secret-token')
            && $request->hasHeader('X-GitHub-Api-Version', '2022-11-28')
            && $request->hasHeader('User-Agent'));
    }

    public function test_releases_maps_releases_from_the_github_api(): void
    {
        config()->set('services.github.token', null);
        Http::preventStrayRequests();
        Http::fake([
            'https://api.github.com/repos/laravel/framework/releases*' => Http::response([
                [
                    'id' => 1002,
                    'tag_name' => 'v12.0.0',
                    'name' => 'Laravel 12',
                    'html_url' => 'https://github.com/laravel/framework/releases/tag/v12.0.0',
                    'body' => "Release notes.\nMore details.",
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
                ],
                [
                    'id' => 1001,
                    'tag_name' => 'v12.0.0-beta.1',
                    'name' => '',
                    'html_url' => null,
                    'body' => '',
                    'author' => null,
                    'prerelease' => true,
                    'draft' => true,
                    'assets' => [],
                    'published_at' => null,
                ],
                [
                    'id' => 1000,
                    'tag_name' => '',
                ],
            ]),
        ]);

        $releases = (new GitHubService)->releases('laravel/framework');

        $this->assertSame([
            [
                'github_id' => 1002,
                'tag_name' => 'v12.0.0',
                'name' => 'Laravel 12',
                'url' => 'https://github.com/laravel/framework/releases/tag/v12.0.0',
                'body' => "Release notes.\nMore details.",
                'author_login' => 'taylorotwell',
                'author_avatar_url' => 'https://avatars.githubusercontent.com/u/463230?v=4',
                'is_prerelease' => false,
                'is_draft' => false,
                'assets_count' => 2,
                'published_at' => '2026-01-15T10:00:00+00:00',
            ],
            [
                'github_id' => 1001,
                'tag_name' => 'v12.0.0-beta.1',
                'name' => null,
                'url' => 'https://github.com/laravel/framework/releases/tag/v12.0.0-beta.1',
                'body' => null,
                'author_login' => null,
                'author_avatar_url' => null,
                'is_prerelease' => true,
                'is_draft' => true,
                'assets_count' => 0,
                'published_at' => null,
            ],
        ], $releases->all());

        Http::assertSent(fn (Request $request): bool => str_starts_with($request->url(), 'https://api.github.com/repos/laravel/framework/releases?')
            && $request['per_page'] === 30);
    }

    public function test_releases_returns_an_empty_collection_when_the_repository_is_not_found(): void
    {
        config()->set('services.github.token', null);
        Http::preventStrayRequests();
        Http::fake([
            'https://api.github.com/repos/laravel/missing/releases*' => Http::response(['message' => 'Not Found'], 404),
        ]);

        $releases = (new GitHubService)->releases('laravel/missing');

        $this->assertTrue($releases->isEmpty());
    }

    public function test_requests_throw_a_github_exception_when_github_is_unreachable(): void
    {
        config()->set('services.github.token', null);
        Http::preventStrayRequests();
        Http::fake([
            'https://api.github.com/repos/laravel/framework' => Http::response(['message' => 'API rate limit exceeded'], 403),
            'https://api.github.com/repos/laravel/framework/releases*' => Http::response(['message' => 'API rate limit exceeded'], 403),
        ]);

        $service = new GitHubService;

        try {
            $service->find('laravel/framework');
            $this->fail('Expected GitHubException was not thrown.');
        } catch (GitHubException $exception) {
            $this->assertSame('Unable to reach GitHub. Please try again later.', $exception->getMessage());
        }

        $this->expectException(GitHubException::class);
        $this->expectExceptionMessage('Unable to reach GitHub. Please try again later.');

        $service->releases('laravel/framework');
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
