<?php

namespace App\Http\Controllers;

use App\Models\Feed;
use App\Models\FeedItem;
use App\Models\User;
use App\Services\FeedException;
use App\Services\FeedService;
use Illuminate\Database\Eloquent\Builder;
use Illuminate\Http\RedirectResponse;
use Illuminate\Http\Request;
use Illuminate\Support\Collection;
use Inertia\Inertia;
use Inertia\Response;

class FeedController extends Controller
{
    public function __construct(private readonly FeedService $feedService)
    {
        //
    }

    /**
     * Display the current user's tracked feeds.
     */
    public function index(Request $request): Response
    {
        /** @var User $user */
        $user = $request->user();
        $search = trim((string) $request->string('search'));

        $feeds = $user->feeds()
            ->withCount('items')
            ->when($search !== '', function (Builder $query) use ($search): void {
                $query->where(function (Builder $query) use ($search): void {
                    $query->where('feeds.title', 'like', '%'.$search.'%')
                        ->orWhere('feeds.url', 'like', '%'.$search.'%')
                        ->orWhere('feeds.website_url', 'like', '%'.$search.'%')
                        ->orWhere('feeds.description', 'like', '%'.$search.'%');
                });
            })
            ->orderBy('feeds.title')
            ->orderBy('feeds.id')
            ->paginate(12)
            ->withQueryString()
            ->through(fn (Feed $feed): array => $this->feedPayload($feed));

        return Inertia::render('feeds/Index', [
            'feeds' => $feeds,
            'filters' => [
                'search' => $search,
            ],
        ]);
    }

    /**
     * Display a tracked feed with its items.
     */
    public function show(Request $request, Feed $feed): Response
    {
        /** @var User $user */
        $user = $request->user();

        abort_unless($user->feeds()->whereKey($feed->id)->exists(), 404);

        $search = trim((string) $request->string('search'));

        $items = $feed->items()
            ->when($search !== '', function (Builder $query) use ($search): void {
                $query->where(function (Builder $query) use ($search): void {
                    $query->where('title', 'like', '%'.$search.'%')
                        ->orWhere('summary', 'like', '%'.$search.'%')
                        ->orWhere('author', 'like', '%'.$search.'%');
                });
            })
            ->orderByDesc('published_at')
            ->orderByDesc('id')
            ->paginate(10)
            ->withQueryString()
            ->through(fn (FeedItem $item): array => $this->itemPayload($item));

        return Inertia::render('feeds/Show', [
            'feed' => $this->feedPayload($feed->loadCount('items')),
            'items' => $items,
            'filters' => [
                'search' => $search,
            ],
        ]);
    }

    /**
     * Add a feed to the current user's list and load its latest content.
     */
    public function store(Request $request): RedirectResponse
    {
        /** @var User $user */
        $user = $request->user();

        $validated = $request->validate([
            'url' => ['required', 'string', 'max:2048'],
        ]);

        $url = trim((string) $validated['url']);
        $normalizedUrl = $this->feedService->normalizeUrl($url);

        $feed = Feed::query()->where('url', $url)->first()
            ?? ($normalizedUrl !== null ? Feed::query()->where('url', $normalizedUrl)->first() : null);

        if ($feed === null) {
            try {
                $result = $this->feedService->fetch($url);
            } catch (FeedException $exception) {
                return back()->withErrors(['url' => $exception->getMessage()]);
            }

            if ($result === null) {
                return back()->withErrors(['url' => __('That URL does not look like a valid RSS or Atom feed.')]);
            }

            $feed = Feed::query()->where('url', $result['feed']['url'])->first();

            if ($feed === null) {
                $feed = Feed::query()->create([
                    ...$result['feed'],
                    'synced_at' => now(),
                ]);
            }

            $this->syncItems($feed, $result['items']);
        }

        $user->feeds()->syncWithoutDetaching([$feed->id]);

        Inertia::flash('toast', [
            'type' => 'success',
            'message' => __('Feed added.'),
        ]);

        return back();
    }

    /**
     * Refresh a feed's own details.
     */
    public function refreshData(Request $request, Feed $feed): RedirectResponse
    {
        /** @var User $user */
        $user = $request->user();

        abort_unless($user->feeds()->whereKey($feed->id)->exists(), 404);

        try {
            $feedData = $this->feedService->find($feed->url);
        } catch (FeedException $exception) {
            Inertia::flash('toast', [
                'type' => 'error',
                'message' => $exception->getMessage(),
            ]);

            return back();
        }

        if ($feedData === null) {
            Inertia::flash('toast', [
                'type' => 'error',
                'message' => __('That feed could not be found.'),
            ]);

            return back();
        }

        $feed->update([
            ...$feedData,
            'synced_at' => now(),
        ]);

        Inertia::flash('toast', [
            'type' => 'success',
            'message' => __('Feed data refreshed.'),
        ]);

        return back();
    }

    /**
     * Refresh a feed's items.
     */
    public function refreshItems(Request $request, Feed $feed): RedirectResponse
    {
        /** @var User $user */
        $user = $request->user();

        abort_unless($user->feeds()->whereKey($feed->id)->exists(), 404);

        try {
            $items = $this->feedService->items($feed->url);
        } catch (FeedException $exception) {
            Inertia::flash('toast', [
                'type' => 'error',
                'message' => $exception->getMessage(),
            ]);

            return back();
        }

        $this->syncItems($feed, $items);

        Inertia::flash('toast', [
            'type' => 'success',
            'message' => __('Feed items refreshed.'),
        ]);

        return back();
    }

    /**
     * Remove a feed from the current user's list.
     */
    public function destroy(Request $request, Feed $feed): RedirectResponse
    {
        /** @var User $user */
        $user = $request->user();

        $user->feeds()->detach($feed->id);

        Inertia::flash('toast', [
            'type' => 'success',
            'message' => __('Feed removed.'),
        ]);

        return redirect()->route('feeds.index');
    }

    /**
     * @param  Collection<int, array{guid: string, title: string|null, url: string|null, summary: string|null, author: string|null, image_url: string|null, published_at: string|null}>  $items
     */
    private function syncItems(Feed $feed, Collection $items): void
    {
        $now = now();

        foreach ($items as $itemData) {
            FeedItem::query()->updateOrCreate(
                ['guid' => $itemData['guid']],
                [
                    'feed_id' => $feed->id,
                    ...$itemData,
                    'synced_at' => $now,
                ],
            );
        }
    }

    /**
     * @return array{id: int, url: string, website_url: string|null, title: string|null, description: string|null, type: string, image_url: string|null, synced_at: string|null, items_count: int}
     */
    private function feedPayload(Feed $feed): array
    {
        return [
            'id' => $feed->id,
            'url' => $feed->url,
            'website_url' => $feed->website_url,
            'title' => $feed->title,
            'description' => $feed->description,
            'type' => $feed->type,
            'image_url' => $feed->image_url,
            'synced_at' => $feed->synced_at?->toIso8601String(),
            'items_count' => (int) ($feed->items_count ?? 0),
        ];
    }

    /**
     * @return array{id: int, guid: string, title: string|null, url: string|null, summary: string|null, author: string|null, image_url: string|null, published_at: string|null, synced_at: string|null}
     */
    private function itemPayload(FeedItem $item): array
    {
        return [
            'id' => $item->id,
            'guid' => $item->guid,
            'title' => $item->title,
            'url' => $item->url,
            'summary' => $item->summary,
            'author' => $item->author,
            'image_url' => $item->image_url,
            'published_at' => $item->published_at?->toIso8601String(),
            'synced_at' => $item->synced_at?->toIso8601String(),
        ];
    }
}
