<?php

namespace App\Services;

use Illuminate\Http\Client\ConnectionException;
use Illuminate\Http\Client\PendingRequest;
use Illuminate\Http\Client\RequestException;
use Illuminate\Support\Carbon;
use Illuminate\Support\Collection;
use Illuminate\Support\Facades\Http;

class GitHubService
{
    private const API_URL = 'https://api.github.com';

    private const RESULTS_PER_PAGE = 10;

    /**
     * Search GitHub repositories by name or URL.
     *
     * @return Collection<int, array{github_id: int, name: string, url: string, description: string|null, language: string|null, license: string|null, default_branch: string|null, topics: array<int, string>|null, avatar_url: string|null, homepage: string|null, is_archived: bool, stars_count: int, forks_count: int, issues_count: int, watchers_count: int, pushed_at: string|null, github_created_at: string|null}>
     */
    public function search(string $query): Collection
    {
        $query = trim($query);

        if ($query === '') {
            return collect();
        }

        $reference = $this->parseRepositoryReference($query);

        if ($reference !== null) {
            $repository = $this->find($reference['value']);

            return $repository === null ? collect() : collect([$repository]);
        }

        return $this->searchRepositories($query);
    }

    /**
     * Find a single repository by its "owner/name" full name.
     *
     * @return array{github_id: int, name: string, url: string, description: string|null, language: string|null, license: string|null, default_branch: string|null, topics: array<int, string>|null, avatar_url: string|null, homepage: string|null, is_archived: bool, stars_count: int, forks_count: int, issues_count: int, watchers_count: int, pushed_at: string|null, github_created_at: string|null}|null
     */
    public function find(string $name): ?array
    {
        $name = trim($name, " \t\n\r\0\x0B/");

        if (! $this->isValidFullName($name)) {
            return null;
        }

        $data = $this->send('/repos/'.$this->encodeFullName($name));

        if (! is_array($data) || ! is_string($data['full_name'] ?? null)) {
            return null;
        }

        return $this->mapRepository($data);
    }

    /**
     * Fetch recent releases for a repository.
     *
     * @return Collection<int, array{github_id: int, tag_name: string, name: string|null, url: string, body: string|null, author_login: string|null, author_avatar_url: string|null, is_prerelease: bool, is_draft: bool, assets_count: int, published_at: string|null}>
     */
    public function releases(string $name, int $perPage = 30): Collection
    {
        $name = trim($name, " \t\n\r\0\x0B/");

        if (! $this->isValidFullName($name)) {
            return collect();
        }

        $items = $this->send('/repos/'.$this->encodeFullName($name).'/releases', [
            'per_page' => $perPage,
        ]);

        if (! is_array($items)) {
            return collect();
        }

        $releases = [];

        foreach ($items as $item) {
            if (! is_array($item)) {
                continue;
            }

            $githubId = $item['id'] ?? null;
            $tagName = $item['tag_name'] ?? null;

            if (! is_int($githubId) || ! is_string($tagName) || trim($tagName) === '') {
                continue;
            }

            $releases[] = $this->mapRelease($name, $githubId, $tagName, $item);
        }

        return collect($releases);
    }

    /**
     * @return Collection<int, array{github_id: int, name: string, url: string, description: string|null, language: string|null, license: string|null, default_branch: string|null, topics: array<int, string>|null, avatar_url: string|null, homepage: string|null, is_archived: bool, stars_count: int, forks_count: int, issues_count: int, watchers_count: int, pushed_at: string|null, github_created_at: string|null}>
     */
    private function searchRepositories(string $query): Collection
    {
        $data = $this->send('/search/repositories', [
            'q' => $query,
            'per_page' => self::RESULTS_PER_PAGE,
        ]);

        $items = is_array($data) ? ($data['items'] ?? null) : null;

        if (! is_array($items)) {
            return collect();
        }

        $repositories = [];

        foreach ($items as $item) {
            if (! is_array($item) || ! is_int($item['id'] ?? null) || ! is_string($item['full_name'] ?? null)) {
                continue;
            }

            $repositories[] = $this->mapRepository($item);
        }

        return collect($repositories);
    }

    /**
     * @param  array<mixed>  $data
     * @return array{github_id: int, name: string, url: string, description: string|null, language: string|null, license: string|null, default_branch: string|null, topics: array<int, string>|null, avatar_url: string|null, homepage: string|null, is_archived: bool, stars_count: int, forks_count: int, issues_count: int, watchers_count: int, pushed_at: string|null, github_created_at: string|null}
     */
    private function mapRepository(array $data): array
    {
        $githubId = (int) $data['id'];
        $name = trim((string) $data['full_name']);

        $description = $data['description'] ?? null;
        $description = is_string($description) ? trim($description) : '';

        if ($description === '') {
            $description = null;
        }

        $license = data_get($data, 'license.spdx_id') ?? data_get($data, 'license.name');

        if ($license === 'NOASSERTION') {
            $license = null;
        }

        $homepage = $data['homepage'] ?? null;
        $homepage = is_string($homepage) ? trim($homepage) : '';

        if ($homepage === '') {
            $homepage = null;
        }

        $avatarUrl = data_get($data, 'owner.avatar_url');

        return [
            'github_id' => $githubId,
            'name' => $name,
            'url' => is_string($data['html_url'] ?? null) && $data['html_url'] !== ''
                ? $data['html_url']
                : 'https://github.com/'.$name,
            'description' => $description,
            'language' => $this->stringOrNull($data['language'] ?? null),
            'license' => $this->stringOrNull($license),
            'default_branch' => $this->stringOrNull($data['default_branch'] ?? null),
            'topics' => $this->mapTopics($data['topics'] ?? null),
            'avatar_url' => $this->stringOrNull($avatarUrl),
            'homepage' => $homepage,
            'is_archived' => (bool) ($data['archived'] ?? false),
            'stars_count' => $this->integerOrZero($data['stargazers_count'] ?? null),
            'forks_count' => $this->integerOrZero($data['forks_count'] ?? null),
            'issues_count' => $this->integerOrZero($data['open_issues_count'] ?? null),
            'watchers_count' => $this->integerOrZero($data['watchers_count'] ?? $data['subscribers_count'] ?? null),
            'pushed_at' => $this->dateOrNull($data['pushed_at'] ?? null),
            'github_created_at' => $this->dateOrNull($data['created_at'] ?? null),
        ];
    }

    /**
     * @param  array<mixed>  $data
     * @return array{github_id: int, tag_name: string, name: string|null, url: string, body: string|null, author_login: string|null, author_avatar_url: string|null, is_prerelease: bool, is_draft: bool, assets_count: int, published_at: string|null}
     */
    private function mapRelease(string $repositoryName, int $githubId, string $tagName, array $data): array
    {
        $name = $this->stringOrNull($data['name'] ?? null);
        $body = $data['body'] ?? null;
        $body = is_string($body) ? trim($body) : '';

        if ($body === '') {
            $body = null;
        }

        $assets = $data['assets'] ?? null;

        return [
            'github_id' => $githubId,
            'tag_name' => trim($tagName),
            'name' => $name,
            'url' => is_string($data['html_url'] ?? null) && $data['html_url'] !== ''
                ? $data['html_url']
                : 'https://github.com/'.$repositoryName.'/releases/tag/'.trim($tagName),
            'body' => $body,
            'author_login' => $this->stringOrNull(data_get($data, 'author.login')),
            'author_avatar_url' => $this->stringOrNull(data_get($data, 'author.avatar_url')),
            'is_prerelease' => (bool) ($data['prerelease'] ?? false),
            'is_draft' => (bool) ($data['draft'] ?? false),
            'assets_count' => is_array($assets) ? count($assets) : 0,
            'published_at' => $this->dateOrNull($data['published_at'] ?? null),
        ];
    }

    /**
     * @return array<int, string>|null
     */
    private function mapTopics(mixed $topics): ?array
    {
        if (! is_array($topics)) {
            return null;
        }

        $normalized = [];

        foreach ($topics as $topic) {
            if (! is_string($topic)) {
                continue;
            }

            $topic = trim($topic);

            if ($topic !== '') {
                $normalized[] = $topic;
            }
        }

        return $normalized === [] ? null : $normalized;
    }

    private function stringOrNull(mixed $value): ?string
    {
        if (! is_string($value)) {
            return null;
        }

        $value = trim($value);

        return $value === '' ? null : $value;
    }

    private function integerOrZero(mixed $value): int
    {
        return is_numeric($value) ? (int) $value : 0;
    }

    private function dateOrNull(mixed $value): ?string
    {
        if (! is_string($value) || trim($value) === '') {
            return null;
        }

        return Carbon::parse($value)->toIso8601String();
    }

    private function isValidFullName(string $name): bool
    {
        return preg_match('/^[A-Za-z0-9_.-]+\/[A-Za-z0-9_.-]+$/', $name) === 1;
    }

    private function encodeFullName(string $name): string
    {
        return implode('/', array_map(rawurlencode(...), explode('/', $name)));
    }

    /**
     * @return array{type: 'full_name', value: string}|null
     */
    private function parseRepositoryReference(string $query): ?array
    {
        $query = rtrim(trim($query), '/');

        $urlPattern = '/^(?:https?:\/\/)?(?:www\.)?github\.com\/([A-Za-z0-9_.-]+)\/([A-Za-z0-9_.-]+?)(?:\.git)?(?:\/.*)?(?:\?.*)?$/i';

        if (preg_match($urlPattern, $query, $matches) === 1) {
            return ['type' => 'full_name', 'value' => $matches[1].'/'.$matches[2]];
        }

        if ($this->isValidFullName($query)) {
            return ['type' => 'full_name', 'value' => $query];
        }

        return null;
    }

    /**
     * @param  array<string, mixed>  $query
     * @return array<mixed>|null
     */
    private function send(string $path, array $query = []): ?array
    {
        try {
            $response = $this->client()->get(self::API_URL.$path, $query);

            if ($response->status() === 404) {
                return null;
            }

            $data = $response->throw()->json();
        } catch (ConnectionException|RequestException $exception) {
            throw new GitHubException(__('Unable to reach GitHub. Please try again later.'), previous: $exception);
        }

        return is_array($data) ? $data : null;
    }

    private function client(): PendingRequest
    {
        $request = Http::connectTimeout(3)
            ->timeout(5)
            ->acceptJson()
            ->withHeaders([
                'X-GitHub-Api-Version' => '2022-11-28',
                'User-Agent' => (string) config('app.name', 'Laravel'),
            ]);

        $token = config('services.github.token');

        if (is_string($token) && trim($token) !== '') {
            $request = $request->withToken(trim($token));
        }

        return $request;
    }
}
