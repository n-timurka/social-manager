<?php

namespace App\Services;

use App\Models\User;
use Illuminate\Database\Query\Builder;
use Illuminate\Database\Query\JoinClause;
use Illuminate\Pagination\LengthAwarePaginator;
use Illuminate\Support\Carbon;
use Illuminate\Support\Facades\DB;

class ContentFeedService
{
    private const PER_PAGE = 20;

    /**
     * Paginate the latest content across all sources tracked by the given user.
     *
     * @return LengthAwarePaginator<int, array{type: string, id: int, title: string, description: string|null, url: string|null, image_url: string|null, source: array{id: int, name: string, url: string}, published_at: string}>
     */
    public function paginateForUser(User $user, int $perPage = self::PER_PAGE): LengthAwarePaginator
    {
        $userId = $user->id;

        $videos = DB::table('videos')
            ->join('channels', 'channels.id', '=', 'videos.channel_id')
            ->join('channel_user', function (JoinClause $join) use ($userId): void {
                $join->on('channel_user.channel_id', '=', 'channels.id')
                    ->where('channel_user.user_id', '=', $userId);
            })
            ->select([
                DB::raw("'video' as type"),
                'videos.id as id',
                'videos.title as title',
                'videos.description as description',
                'videos.youtube_id as link',
                'videos.thumbnail_url as image_url',
                'channels.id as source_id',
                'channels.title as source_name',
                'channels.youtube_id as source_handle',
                DB::raw('COALESCE(videos.published_at, videos.created_at) as published_at'),
            ]);

        $releases = DB::table('releases')
            ->join('repositories', 'repositories.id', '=', 'releases.repository_id')
            ->join('repository_user', function (JoinClause $join) use ($userId): void {
                $join->on('repository_user.repository_id', '=', 'repositories.id')
                    ->where('repository_user.user_id', '=', $userId);
            })
            ->select([
                DB::raw("'release' as type"),
                'releases.id as id',
                DB::raw("COALESCE(NULLIF(releases.name, ''), releases.tag_name) as title"),
                'releases.body as description',
                'releases.url as link',
                'releases.author_avatar_url as image_url',
                'repositories.id as source_id',
                'repositories.name as source_name',
                'repositories.name as source_handle',
                DB::raw('COALESCE(releases.published_at, releases.created_at) as published_at'),
            ]);

        $feedItems = DB::table('feed_items')
            ->join('feeds', 'feeds.id', '=', 'feed_items.feed_id')
            ->join('feed_user', function (JoinClause $join) use ($userId): void {
                $join->on('feed_user.feed_id', '=', 'feeds.id')
                    ->where('feed_user.user_id', '=', $userId);
            })
            ->select([
                DB::raw("'feed_item' as type"),
                'feed_items.id as id',
                DB::raw("COALESCE(NULLIF(feed_items.title, ''), feed_items.url, feed_items.guid) as title"),
                'feed_items.summary as description',
                'feed_items.url as link',
                'feed_items.image_url as image_url',
                'feeds.id as source_id',
                DB::raw('COALESCE(feeds.title, feeds.url) as source_name'),
                DB::raw('CAST(feeds.id AS TEXT) as source_handle'),
                DB::raw('COALESCE(feed_items.published_at, feed_items.created_at) as published_at'),
            ]);

        $query = $videos->unionAll($releases)->unionAll($feedItems);

        return $this->orderedUnion($query)
            ->paginate($perPage)
            ->through(fn (object $row): array => $this->itemPayload(get_object_vars($row)));
    }

    private function orderedUnion(Builder $query): Builder
    {
        return $query
            ->orderByDesc('published_at')
            ->orderByDesc('id')
            ->orderBy('type');
    }

    /**
     * @param  array<string, mixed>  $row
     * @return array{type: string, id: int, title: string, description: string|null, url: string|null, image_url: string|null, source: array{id: int, name: string, url: string}, published_at: string}
     */
    private function itemPayload(array $row): array
    {
        $type = is_string($row['type'] ?? null) ? $row['type'] : '';
        $link = is_string($row['link'] ?? null) ? $row['link'] : null;
        $title = is_string($row['title'] ?? null) ? $row['title'] : '';
        $sourceName = is_string($row['source_name'] ?? null) ? $row['source_name'] : '';
        $sourceHandle = $row['source_handle'] ?? '';

        return [
            'type' => $type,
            'id' => is_numeric($row['id'] ?? null) ? (int) $row['id'] : 0,
            'title' => $title !== '' ? $title : __('Untitled'),
            'description' => is_string($row['description'] ?? null) ? $row['description'] : null,
            'url' => $type === 'video' && $link !== null
                ? 'https://www.youtube.com/watch?v='.$link
                : $link,
            'image_url' => is_string($row['image_url'] ?? null) ? $row['image_url'] : null,
            'source' => [
                'id' => is_numeric($row['source_id'] ?? null) ? (int) $row['source_id'] : 0,
                'name' => $sourceName !== '' ? $sourceName : __('Unknown source'),
                'url' => $this->sourceUrl($type, is_scalar($sourceHandle) ? (string) $sourceHandle : ''),
            ],
            'published_at' => Carbon::parse(is_string($row['published_at'] ?? null) ? $row['published_at'] : '')->toIso8601String(),
        ];
    }

    private function sourceUrl(string $type, string $handle): string
    {
        return match ($type) {
            'video' => route('youtube.channels.show', ['channel' => $handle]),
            'release' => route('repos.show', ['repository' => $handle]),
            default => route('feeds.show', ['feed' => $handle]),
        };
    }
}
