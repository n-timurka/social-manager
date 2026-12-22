<?php

namespace App\Http\Controllers;

use App\Models\Channel;
use App\Models\User;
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
            ->through(fn (Channel $channel): array => [
                'id' => $channel->id,
                'youtube_id' => $channel->youtube_id,
                'title' => $channel->title,
                'description' => $channel->description,
                'thumbnail_url' => $channel->thumbnail_url,
                'url' => $channel->url,
                'synced_at' => $channel->synced_at?->toIso8601String(),
            ]);

        return Inertia::render('youtube/Index', [
            'channels' => $channels,
            'filters' => [
                'search' => $search,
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
}
