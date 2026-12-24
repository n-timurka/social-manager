<?php

namespace App\Http\Controllers;

use App\Models\Channel;
use App\Models\User;
use App\Models\Video;
use App\Services\YouTubeException;
use App\Services\YouTubeService;
use Illuminate\Database\Eloquent\Builder;
use Illuminate\Http\JsonResponse;
use Illuminate\Http\RedirectResponse;
use Illuminate\Http\Request;
use Inertia\Inertia;
use Inertia\Response;

class ChannelController extends Controller
{
    public function __construct(private readonly YouTubeService $youTubeService)
    {
        //
    }

    /**
     * Display the current user's YouTube channels.
     */
    public function index(Request $request): Response
    {
        /** @var User $user */
        $user = $request->user();
        $search = trim((string) $request->string('search'));

        $channels = $user->channels()
            ->withCount('videos')
            ->when($search !== '', function (Builder $query) use ($search): void {
                $query->where(function (Builder $query) use ($search): void {
                    $query->where('channels.title', 'like', '%'.$search.'%')
                        ->orWhere('channels.description', 'like', '%'.$search.'%');
                });
            })
            ->orderBy('channels.title')
            ->orderBy('channels.id')
            ->paginate(12)
            ->withQueryString()
            ->through(fn (Channel $channel): array => $this->channelPayload($channel));

        return Inertia::render('youtube/Index', [
            'channels' => $channels,
            'filters' => [
                'search' => $search,
            ],
        ]);
    }

    /**
     * Display a channel with its videos.
     */
    public function show(Request $request, Channel $channel): Response
    {
        /** @var User $user */
        $user = $request->user();

        abort_unless($user->channels()->whereKey($channel->id)->exists(), 404);

        $search = trim((string) $request->string('search'));
        $tab = (string) $request->string('tab', 'regular');

        if (! in_array($tab, ['regular', 'shorts'], true)) {
            $tab = 'regular';
        }

        $showShorts = $tab === 'shorts';

        $videos = $channel->videos()
            ->where('is_short', $showShorts)
            ->when($search !== '', function (Builder $query) use ($search): void {
                $query->where(function (Builder $query) use ($search): void {
                    $query->where('title', 'like', '%'.$search.'%')
                        ->orWhere('description', 'like', '%'.$search.'%');
                });
            })
            ->orderByDesc('published_at')
            ->orderByDesc('id')
            ->paginate(12)
            ->withQueryString()
            ->through(fn (Video $video): array => $this->videoPayload($video));

        return Inertia::render('youtube/Channel', [
            'channel' => $this->channelPayload($channel->loadCount('videos')),
            'videos' => Inertia::scroll($videos),
            'counts' => [
                'regular' => $channel->videos()->where('is_short', false)->count(),
                'shorts' => $channel->videos()->where('is_short', true)->count(),
            ],
            'filters' => [
                'search' => $search,
                'tab' => $tab,
            ],
        ]);
    }

    /**
     * Search YouTube for channels matching the given query.
     */
    public function search(Request $request): JsonResponse
    {
        $validated = $request->validate([
            'query' => ['required', 'string', 'max:255'],
        ]);

        try {
            $channels = $this->youTubeService->search((string) $validated['query']);
        } catch (YouTubeException $exception) {
            return response()->json([
                'message' => $exception->getMessage(),
            ], 502);
        }

        return response()->json([
            'channels' => $channels->values()->all(),
        ]);
    }

    /**
     * Add a YouTube channel to the current user's list.
     */
    public function store(Request $request): RedirectResponse
    {
        /** @var User $user */
        $user = $request->user();

        $validated = $request->validate([
            'youtube_id' => ['required', 'string', 'max:255'],
        ]);

        $youtubeId = (string) $validated['youtube_id'];

        $channel = Channel::query()->where('youtube_id', $youtubeId)->first();

        if ($channel === null) {
            try {
                $channelData = $this->youTubeService->find($youtubeId);
            } catch (YouTubeException $exception) {
                return back()->withErrors(['youtube_id' => $exception->getMessage()]);
            }

            if ($channelData === null) {
                return back()->withErrors(['youtube_id' => __('That YouTube channel could not be found.')]);
            }

            $channel = Channel::query()->create([
                ...$channelData,
                'synced_at' => now(),
            ]);
        }

        $user->channels()->syncWithoutDetaching([$channel->id]);

        Inertia::flash('toast', [
            'type' => 'success',
            'message' => __('Channel added.'),
        ]);

        return back();
    }

    /**
     * Refresh a channel's own details from YouTube.
     */
    public function refreshData(Request $request, Channel $channel): RedirectResponse
    {
        /** @var User $user */
        $user = $request->user();

        abort_unless($user->channels()->whereKey($channel->id)->exists(), 404);

        try {
            $channelData = $this->youTubeService->find($channel->youtube_id);
        } catch (YouTubeException $exception) {
            Inertia::flash('toast', [
                'type' => 'error',
                'message' => $exception->getMessage(),
            ]);

            return back();
        }

        if ($channelData === null) {
            Inertia::flash('toast', [
                'type' => 'error',
                'message' => __('That YouTube channel could not be found.'),
            ]);

            return back();
        }

        $channel->update([
            ...$channelData,
            'synced_at' => now(),
        ]);

        Inertia::flash('toast', [
            'type' => 'success',
            'message' => __('Channel data refreshed.'),
        ]);

        return back();
    }

    /**
     * Refresh a channel's videos from YouTube.
     */
    public function refreshVideos(Request $request, Channel $channel): RedirectResponse
    {
        /** @var User $user */
        $user = $request->user();

        abort_unless($user->channels()->whereKey($channel->id)->exists(), 404);

        try {
            $videos = $this->youTubeService->videos($channel->youtube_id);
        } catch (YouTubeException $exception) {
            Inertia::flash('toast', [
                'type' => 'error',
                'message' => $exception->getMessage(),
            ]);

            return back();
        }

        $now = now();

        foreach ($videos as $videoData) {
            Video::query()->updateOrCreate(
                ['youtube_id' => $videoData['youtube_id']],
                [
                    'channel_id' => $channel->id,
                    ...$videoData,
                    'synced_at' => $now,
                ],
            );
        }

        Inertia::flash('toast', [
            'type' => 'success',
            'message' => __('Videos refreshed.'),
        ]);

        return back();
    }

    /**
     * Remove a YouTube channel from the current user's list.
     */
    public function destroy(Request $request, Channel $channel): RedirectResponse
    {
        /** @var User $user */
        $user = $request->user();

        $user->channels()->detach($channel->id);

        Inertia::flash('toast', [
            'type' => 'success',
            'message' => __('Channel removed.'),
        ]);

        return back();
    }

    /**
     * @return array{id: int, youtube_id: string, title: string, description: string|null, custom_url: string|null, thumbnail_url: string|null, banner_url: string|null, url: string, published_at: string|null, video_count: int|null, view_count: int|null, subscribers_count: int|null, comment_count: int|null, synced_at: string|null, videos_count: int}
     */
    private function channelPayload(Channel $channel): array
    {
        return [
            'id' => $channel->id,
            'youtube_id' => $channel->youtube_id,
            'title' => $channel->title,
            'description' => $channel->description,
            'custom_url' => $channel->custom_url,
            'thumbnail_url' => $channel->thumbnail_url,
            'banner_url' => $channel->banner_url,
            'url' => $channel->url,
            'published_at' => $channel->published_at?->toIso8601String(),
            'video_count' => $channel->video_count,
            'view_count' => $channel->view_count,
            'subscribers_count' => $channel->subscribers_count,
            'comment_count' => $channel->comment_count,
            'synced_at' => $channel->synced_at?->toIso8601String(),
            'videos_count' => (int) ($channel->videos_count ?? 0),
        ];
    }

    /**
     * @return array{id: int, youtube_id: string, title: string, description: string|null, thumbnail_url: string|null, url: string, duration: string|null, tags: array<int, string>|null, view_count: int|null, like_count: int|null, dislike_count: int|null, comment_count: int|null, is_short: bool, is_embeddable: bool, published_at: string|null, synced_at: string|null}
     */
    private function videoPayload(Video $video): array
    {
        return [
            'id' => $video->id,
            'youtube_id' => $video->youtube_id,
            'title' => $video->title,
            'description' => $video->description,
            'thumbnail_url' => $video->thumbnail_url,
            'url' => $video->url,
            'duration' => $video->duration,
            'tags' => $video->tags,
            'view_count' => $video->view_count,
            'like_count' => $video->like_count,
            'dislike_count' => $video->dislike_count,
            'comment_count' => $video->comment_count,
            'is_short' => $video->is_short,
            'is_embeddable' => $video->is_embeddable,
            'published_at' => $video->published_at?->toIso8601String(),
            'synced_at' => $video->synced_at?->toIso8601String(),
        ];
    }
}
