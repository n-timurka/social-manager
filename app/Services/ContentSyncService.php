<?php

namespace App\Services;

use App\Models\Channel;
use App\Models\Feed;
use App\Models\FeedItem;
use App\Models\Release;
use App\Models\Repository;
use App\Models\User;
use App\Models\Video;
use Illuminate\Support\Collection;
use Illuminate\Support\Facades\Log;

class ContentSyncService
{
    public function __construct(
        private readonly YouTubeService $youTubeService,
        private readonly GitHubService $gitHubService,
        private readonly FeedService $feedService,
    ) {
        //
    }

    /**
     * Sync the latest content for every source tracked by the given user.
     *
     * @return array{synced: int, failed: int}
     */
    public function syncForUser(User $user): array
    {
        $result = ['synced' => 0, 'failed' => 0];

        foreach ($user->channels()->get() as $channel) {
            $this->attemptSync(
                fn (): int => $this->syncChannelVideos($channel),
                ['channel_id' => $channel->id],
                $result,
            );
        }

        foreach ($user->repositories()->get() as $repository) {
            $this->attemptSync(
                fn (): int => $this->syncRepositoryReleases($repository),
                ['repository_id' => $repository->id],
                $result,
            );
        }

        foreach ($user->feeds()->get() as $feed) {
            $this->attemptSync(
                fn (): int => $this->syncFeedItems($feed),
                ['feed_id' => $feed->id],
                $result,
            );
        }

        return $result;
    }

    /**
     * Sync the latest content for every source that is tracked by at least one user.
     *
     * @return array{synced: int, failed: int}
     */
    public function syncAll(): array
    {
        $result = ['synced' => 0, 'failed' => 0];

        $channels = Channel::query()->whereHas('users')->get();

        foreach ($channels as $channel) {
            $this->attemptSync(
                fn (): int => $this->syncChannelVideos($channel),
                ['channel_id' => $channel->id],
                $result,
            );
        }

        $repositories = Repository::query()->whereHas('users')->get();

        foreach ($repositories as $repository) {
            $this->attemptSync(
                fn (): int => $this->syncRepositoryReleases($repository),
                ['repository_id' => $repository->id],
                $result,
            );
        }

        $feeds = Feed::query()->whereHas('users')->get();

        foreach ($feeds as $feed) {
            $this->attemptSync(
                fn (): int => $this->syncFeedItems($feed),
                ['feed_id' => $feed->id],
                $result,
            );
        }

        return $result;
    }

    /**
     * Fetch and store the latest videos for a channel.
     */
    public function syncChannelVideos(Channel $channel): int
    {
        $videos = $this->youTubeService->videos($channel->youtube_id);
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

        return $videos->count();
    }

    /**
     * Fetch and store the latest releases for a repository.
     */
    public function syncRepositoryReleases(Repository $repository): int
    {
        $releases = $this->gitHubService->releases($repository->name);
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

        return $releases->count();
    }

    /**
     * Fetch and store the latest items for a feed.
     */
    public function syncFeedItems(Feed $feed): int
    {
        return $this->storeFeedItems($feed, $this->feedService->items($feed->url));
    }

    /**
     * Store the given feed items for a feed.
     *
     * @param  Collection<int, array{guid: string, title: string|null, url: string|null, summary: string|null, author: string|null, image_url: string|null, published_at: string|null}>  $items
     */
    public function storeFeedItems(Feed $feed, Collection $items): int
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

        return $items->count();
    }

    /**
     * @param  callable(): int  $callback
     * @param  array<string, mixed>  $context
     * @param  array{synced: int, failed: int}  $result
     */
    private function attemptSync(callable $callback, array $context, array &$result): void
    {
        try {
            $result['synced'] += $callback();
        } catch (\Throwable $exception) {
            $result['failed']++;

            Log::warning('Content sync failed.', [
                ...$context,
                'error' => $exception->getMessage(),
            ]);
        }
    }
}
