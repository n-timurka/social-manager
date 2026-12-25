<?php

namespace App\Http\Controllers;

use App\Models\Release;
use App\Models\Repository;
use App\Models\User;
use App\Services\GitHubException;
use App\Services\GitHubService;
use Illuminate\Database\Eloquent\Builder;
use Illuminate\Http\JsonResponse;
use Illuminate\Http\RedirectResponse;
use Illuminate\Http\Request;
use Inertia\Inertia;
use Inertia\Response;

class RepositoryController extends Controller
{
    public function __construct(private readonly GitHubService $gitHubService)
    {
        //
    }

    /**
     * Display the current user's tracked GitHub repositories.
     */
    public function index(Request $request): Response
    {
        /** @var User $user */
        $user = $request->user();
        $search = trim((string) $request->string('search'));

        $repositories = $user->repositories()
            ->withCount('releases')
            ->when($search !== '', function (Builder $query) use ($search): void {
                $query->where(function (Builder $query) use ($search): void {
                    $query->where('repositories.name', 'like', '%'.$search.'%')
                        ->orWhere('repositories.description', 'like', '%'.$search.'%')
                        ->orWhere('repositories.language', 'like', '%'.$search.'%');
                });
            })
            ->orderBy('repositories.name')
            ->orderBy('repositories.id')
            ->paginate(12)
            ->withQueryString()
            ->through(fn (Repository $repository): array => $this->repositoryPayload($repository));

        return Inertia::render('repos/Index', [
            'repositories' => $repositories,
            'filters' => [
                'search' => $search,
            ],
        ]);
    }

    /**
     * Display a tracked repository with its releases.
     */
    public function show(Request $request, Repository $repository): Response
    {
        /** @var User $user */
        $user = $request->user();

        abort_unless($user->repositories()->whereKey($repository->id)->exists(), 404);

        $search = trim((string) $request->string('search'));

        $releases = $repository->releases()
            ->when($search !== '', function (Builder $query) use ($search): void {
                $query->where(function (Builder $query) use ($search): void {
                    $query->where('tag_name', 'like', '%'.$search.'%')
                        ->orWhere('name', 'like', '%'.$search.'%')
                        ->orWhere('body', 'like', '%'.$search.'%');
                });
            })
            ->orderByDesc('published_at')
            ->orderByDesc('id')
            ->paginate(10)
            ->withQueryString()
            ->through(fn (Release $release): array => $this->releasePayload($release));

        return Inertia::render('repos/Show', [
            'repository' => $this->repositoryPayload($repository->loadCount('releases')),
            'releases' => $releases,
            'filters' => [
                'search' => $search,
            ],
        ]);
    }

    /**
     * Search GitHub for repositories matching the given query.
     */
    public function search(Request $request): JsonResponse
    {
        $validated = $request->validate([
            'query' => ['required', 'string', 'max:255'],
        ]);

        try {
            $repositories = $this->gitHubService->search((string) $validated['query']);
        } catch (GitHubException $exception) {
            return response()->json([
                'message' => $exception->getMessage(),
            ], 502);
        }

        return response()->json([
            'repositories' => $repositories->values()->all(),
        ]);
    }

    /**
     * Add a GitHub repository to the current user's list.
     */
    public function store(Request $request): RedirectResponse
    {
        /** @var User $user */
        $user = $request->user();

        $validated = $request->validate([
            'name' => ['required', 'string', 'max:255'],
        ]);

        $name = trim((string) $validated['name']);

        $repository = Repository::query()->where('name', $name)->first();

        if ($repository === null) {
            try {
                $repositoryData = $this->gitHubService->find($name);
            } catch (GitHubException $exception) {
                return back()->withErrors(['name' => $exception->getMessage()]);
            }

            if ($repositoryData === null) {
                return back()->withErrors(['name' => __('That GitHub repository could not be found.')]);
            }

            $repository = Repository::query()->create([
                ...$repositoryData,
                'synced_at' => now(),
            ]);
        }

        $user->repositories()->syncWithoutDetaching([$repository->id]);

        Inertia::flash('toast', [
            'type' => 'success',
            'message' => __('Repository added.'),
        ]);

        return back();
    }

    /**
     * Refresh a repository's own details from GitHub.
     */
    public function refreshData(Request $request, Repository $repository): RedirectResponse
    {
        /** @var User $user */
        $user = $request->user();

        abort_unless($user->repositories()->whereKey($repository->id)->exists(), 404);

        try {
            $repositoryData = $this->gitHubService->find($repository->name);
        } catch (GitHubException $exception) {
            Inertia::flash('toast', [
                'type' => 'error',
                'message' => $exception->getMessage(),
            ]);

            return back();
        }

        if ($repositoryData === null) {
            Inertia::flash('toast', [
                'type' => 'error',
                'message' => __('That GitHub repository could not be found.'),
            ]);

            return back();
        }

        $repository->update([
            ...$repositoryData,
            'synced_at' => now(),
        ]);

        Inertia::flash('toast', [
            'type' => 'success',
            'message' => __('Repository data refreshed.'),
        ]);

        return back();
    }

    /**
     * Refresh a repository's releases from GitHub.
     */
    public function refreshReleases(Request $request, Repository $repository): RedirectResponse
    {
        /** @var User $user */
        $user = $request->user();

        abort_unless($user->repositories()->whereKey($repository->id)->exists(), 404);

        try {
            $releases = $this->gitHubService->releases($repository->name);
        } catch (GitHubException $exception) {
            Inertia::flash('toast', [
                'type' => 'error',
                'message' => $exception->getMessage(),
            ]);

            return back();
        }

        $now = now();

        foreach ($releases as $releaseData) {
            Release::query()->updateOrCreate(
                ['github_id' => $releaseData['github_id']],
                [
                    'repository_id' => $repository->id,
                    ...$releaseData,
                    'synced_at' => $now,
                ],
            );
        }

        Inertia::flash('toast', [
            'type' => 'success',
            'message' => __('Releases refreshed.'),
        ]);

        return back();
    }

    /**
     * Remove a GitHub repository from the current user's list.
     */
    public function destroy(Request $request, Repository $repository): RedirectResponse
    {
        /** @var User $user */
        $user = $request->user();

        $user->repositories()->detach($repository->id);

        Inertia::flash('toast', [
            'type' => 'success',
            'message' => __('Repository removed.'),
        ]);

        return redirect()->route('repos.index');
    }

    /**
     * @return array{id: int, github_id: int, name: string, url: string, description: string|null, language: string|null, license: string|null, default_branch: string|null, topics: array<int, string>|null, avatar_url: string|null, homepage: string|null, is_archived: bool, stars_count: int, forks_count: int, issues_count: int, watchers_count: int, pushed_at: string|null, github_created_at: string|null, synced_at: string|null, releases_count: int}
     */
    private function repositoryPayload(Repository $repository): array
    {
        return [
            'id' => $repository->id,
            'github_id' => $repository->github_id,
            'name' => $repository->name,
            'url' => $repository->url,
            'description' => $repository->description,
            'language' => $repository->language,
            'license' => $repository->license,
            'default_branch' => $repository->default_branch,
            'topics' => $repository->topics,
            'avatar_url' => $repository->avatar_url,
            'homepage' => $repository->homepage,
            'is_archived' => $repository->is_archived,
            'stars_count' => $repository->stars_count,
            'forks_count' => $repository->forks_count,
            'issues_count' => $repository->issues_count,
            'watchers_count' => $repository->watchers_count,
            'pushed_at' => $repository->pushed_at?->toIso8601String(),
            'github_created_at' => $repository->github_created_at?->toIso8601String(),
            'synced_at' => $repository->synced_at?->toIso8601String(),
            'releases_count' => (int) ($repository->releases_count ?? 0),
        ];
    }

    /**
     * @return array{id: int, github_id: int, tag_name: string, name: string|null, url: string, body: string|null, author_login: string|null, author_avatar_url: string|null, is_prerelease: bool, is_draft: bool, assets_count: int, published_at: string|null, synced_at: string|null}
     */
    private function releasePayload(Release $release): array
    {
        return [
            'id' => $release->id,
            'github_id' => $release->github_id,
            'tag_name' => $release->tag_name,
            'name' => $release->name,
            'url' => $release->url,
            'body' => $release->body,
            'author_login' => $release->author_login,
            'author_avatar_url' => $release->author_avatar_url,
            'is_prerelease' => $release->is_prerelease,
            'is_draft' => $release->is_draft,
            'assets_count' => $release->assets_count,
            'published_at' => $release->published_at?->toIso8601String(),
            'synced_at' => $release->synced_at?->toIso8601String(),
        ];
    }
}
