<?php

namespace App\Services;

use Illuminate\Http\Client\ConnectionException;
use Illuminate\Http\Client\PendingRequest;
use Illuminate\Http\Client\RequestException;
use Illuminate\Support\Carbon;
use Illuminate\Support\Collection;
use Illuminate\Support\Facades\Http;
use Illuminate\Support\Str;

class YouTubeService
{
    private const API_URL = 'https://www.googleapis.com/youtube/v3';

    private const RESULTS_PER_PAGE = 10;

    private const DESCRIPTION_MAX_LENGTH = 255;

    private const SHORTS_MAX_DURATION_IN_SECONDS = 60;

    /**
     * Search YouTube channels by name, title, handle, or URL.
     *
     * @return Collection<int, array{youtube_id: string, title: string, description: string|null, thumbnail_url: string|null, custom_url: string|null, banner_url: string|null, url: string, published_at: string|null, video_count: int|null, view_count: int|null, subscribers_count: int|null, comment_count: int|null}>
     */
    public function search(string $query): Collection
    {
        $query = trim($query);

        if ($query === '') {
            return collect();
        }

        $reference = $this->parseChannelReference($query);

        if ($reference === null) {
            return $this->searchChannels($query);
        }

        return match ($reference['type']) {
            'id' => $this->fetchChannels(['id' => $reference['value']]),
            'handle' => $this->fetchChannels(['forHandle' => $reference['value']]),
            'username' => $this->fetchChannels(['forUsername' => $reference['value']]),
            'custom' => $this->searchChannels($reference['value']),
        };
    }

    /**
     * Fetch recent videos for a channel, including duration, tags, statistics, shorts status, and embeddability.
     *
     * @return Collection<int, array{youtube_id: string, title: string, description: string|null, thumbnail_url: string|null, duration: string|null, tags: array<int, string>|null, view_count: int|null, like_count: int|null, dislike_count: int|null, comment_count: int|null, is_short: bool, is_embeddable: bool, published_at: string|null}>
     */
    public function videos(string $channelId, int $maxResults = 50): Collection
    {
        $channelId = trim($channelId);

        if ($channelId === '') {
            return collect();
        }

        $searchItems = $this->request('/search', [
            'part' => 'snippet',
            'type' => 'video',
            'channelId' => $channelId,
            'order' => 'date',
            'maxResults' => $maxResults,
        ]);

        $videoIds = [];

        foreach ($searchItems as $item) {
            if (! is_array($item)) {
                continue;
            }

            $videoId = data_get($item, 'id.videoId');

            if (is_string($videoId) && $videoId !== '') {
                $videoIds[] = $videoId;
            }
        }

        if ($videoIds === []) {
            return collect();
        }

        $videoItems = $this->request('/videos', [
            'part' => 'snippet,contentDetails,statistics,status',
            'id' => implode(',', array_values(array_unique($videoIds))),
        ]);

        /** @var array<int, array{youtube_id: string, title: string, description: string|null, thumbnail_url: string|null, duration: string|null, tags: array<int, string>|null, view_count: int|null, like_count: int|null, dislike_count: int|null, comment_count: int|null, is_short: bool, is_embeddable: bool, published_at: string|null}> $videos */
        $videos = [];

        foreach ($videoItems as $item) {
            if (! is_array($item)) {
                continue;
            }

            $videoId = $item['id'] ?? null;
            $snippet = $item['snippet'] ?? null;

            if (! is_string($videoId) || $videoId === '' || ! is_array($snippet)) {
                continue;
            }

            $videos[] = $this->mapVideo($videoId, $snippet, $item);
        }

        return collect($videos);
    }

    /**
     * Find a single channel by its YouTube channel ID.
     *
     * @return array{youtube_id: string, title: string, description: string|null, thumbnail_url: string|null, custom_url: string|null, banner_url: string|null, url: string, published_at: string|null, video_count: int|null, view_count: int|null, subscribers_count: int|null, comment_count: int|null}|null
     */
    public function find(string $youtubeId): ?array
    {
        $query = trim($youtubeId);

        if ($query === '') {
            return null;
        }

        return $this->fetchChannels(['id' => $query])->first();
    }

    /**
     * @return Collection<int, array{youtube_id: string, title: string, description: string|null, thumbnail_url: string|null, custom_url: string|null, banner_url: string|null, url: string, published_at: string|null, video_count: int|null, view_count: int|null, subscribers_count: int|null, comment_count: int|null}>
     */
    private function searchChannels(string $query): Collection
    {
        $items = $this->request('/search', [
            'part' => 'snippet',
            'type' => 'channel',
            'q' => $query,
            'maxResults' => self::RESULTS_PER_PAGE,
        ]);

        /** @var array<int, array{youtube_id: string, title: string, description: string|null, thumbnail_url: string|null, custom_url: string|null, banner_url: string|null, url: string, published_at: string|null, video_count: int|null, view_count: int|null, subscribers_count: int|null, comment_count: int|null}> $channels */
        $channels = [];

        foreach ($items as $item) {
            if (! is_array($item)) {
                continue;
            }

            $channelId = data_get($item, 'id.channelId');
            $snippet = $item['snippet'] ?? null;

            if (! is_string($channelId) || $channelId === '' || ! is_array($snippet)) {
                continue;
            }

            $channels[] = $this->mapChannel($channelId, $snippet);
        }

        return collect($channels);
    }

    /**
     * @param  array<string, mixed>  $query
     * @return Collection<int, array{youtube_id: string, title: string, description: string|null, thumbnail_url: string|null, custom_url: string|null, banner_url: string|null, url: string, published_at: string|null, video_count: int|null, view_count: int|null, subscribers_count: int|null, comment_count: int|null}>
     */
    private function fetchChannels(array $query): Collection
    {
        $items = $this->request('/channels', [
            'part' => 'snippet,brandingSettings,statistics',
            ...$query,
        ]);

        /** @var array<int, array{youtube_id: string, title: string, description: string|null, thumbnail_url: string|null, custom_url: string|null, banner_url: string|null, url: string, published_at: string|null, video_count: int|null, view_count: int|null, subscribers_count: int|null, comment_count: int|null}> $channels */
        $channels = [];

        foreach ($items as $item) {
            if (! is_array($item)) {
                continue;
            }

            $channelId = $item['id'] ?? null;
            $snippet = $item['snippet'] ?? null;

            if (! is_string($channelId) || $channelId === '' || ! is_array($snippet)) {
                continue;
            }

            $brandingSettings = is_array($item['brandingSettings'] ?? null) ? $item['brandingSettings'] : [];
            $statistics = is_array($item['statistics'] ?? null) ? $item['statistics'] : [];

            $channels[] = $this->mapChannel($channelId, $snippet, $brandingSettings, $statistics);
        }

        return collect($channels);
    }

    /**
     * @param  array<mixed>  $snippet
     * @param  array<mixed>  $item
     * @return array{youtube_id: string, title: string, description: string|null, thumbnail_url: string|null, duration: string|null, tags: array<int, string>|null, view_count: int|null, like_count: int|null, dislike_count: int|null, comment_count: int|null, is_short: bool, is_embeddable: bool, published_at: string|null}
     */
    private function mapVideo(string $videoId, array $snippet, array $item): array
    {
        $title = trim((string) ($snippet['title'] ?? ''));

        if ($title === '') {
            $title = $videoId;
        }

        $description = $snippet['description'] ?? null;
        $description = is_string($description) ? trim($description) : '';

        if ($description === '') {
            $description = null;
        }

        $thumbnailUrl = data_get($snippet, 'thumbnails.maxres.url')
            ?? data_get($snippet, 'thumbnails.high.url')
            ?? data_get($snippet, 'thumbnails.medium.url')
            ?? data_get($snippet, 'thumbnails.default.url');

        $duration = data_get($item, 'contentDetails.duration');
        $duration = is_string($duration) && trim($duration) !== '' ? $duration : null;
        $publishedAt = $snippet['publishedAt'] ?? null;

        if (is_string($publishedAt) && trim($publishedAt) !== '') {
            $publishedAt = Carbon::parse($publishedAt)->toIso8601String();
        } else {
            $publishedAt = null;
        }

        $tags = $this->mapTags($snippet['tags'] ?? null);
        $statistics = is_array($item['statistics'] ?? null) ? $item['statistics'] : [];

        return [
            'youtube_id' => $videoId,
            'title' => $title,
            'description' => $description,
            'thumbnail_url' => is_string($thumbnailUrl) ? $thumbnailUrl : null,
            'duration' => $duration,
            'tags' => $tags,
            'view_count' => $this->integerOrNull($statistics['viewCount'] ?? null),
            'like_count' => $this->integerOrNull($statistics['likeCount'] ?? null),
            'dislike_count' => $this->integerOrNull($statistics['dislikeCount'] ?? null),
            'comment_count' => $this->integerOrNull($statistics['commentCount'] ?? null),
            'is_short' => $this->isShortVideo($title, $description, $duration),
            'is_embeddable' => (bool) data_get($item, 'status.embeddable', false),
            'published_at' => $publishedAt,
        ];
    }

    /**
     * @param  array<mixed>  $snippet
     * @param  array<mixed>  $brandingSettings
     * @param  array<mixed>  $statistics
     * @return array{youtube_id: string, title: string, description: string|null, thumbnail_url: string|null, custom_url: string|null, banner_url: string|null, url: string, published_at: string|null, video_count: int|null, view_count: int|null, subscribers_count: int|null, comment_count: int|null}
     */
    private function mapChannel(
        string $channelId,
        array $snippet,
        array $brandingSettings = [],
        array $statistics = [],
    ): array {
        $title = trim((string) ($snippet['title'] ?? ''));

        if ($title === '') {
            $title = $channelId;
        }

        $description = $snippet['description'] ?? null;
        $description = is_string($description)
            ? Str::limit(trim($description), self::DESCRIPTION_MAX_LENGTH, '')
            : null;

        if ($description === '') {
            $description = null;
        }

        $thumbnailUrl = data_get($snippet, 'thumbnails.high.url')
            ?? data_get($snippet, 'thumbnails.medium.url')
            ?? data_get($snippet, 'thumbnails.default.url');

        $bannerUrl = data_get($brandingSettings, 'image.bannerExternalUrl');
        $customUrl = $snippet['customUrl'] ?? null;
        $publishedAt = $snippet['publishedAt'] ?? null;

        if (is_string($publishedAt) && trim($publishedAt) !== '') {
            $publishedAt = Carbon::parse($publishedAt)->toIso8601String();
        } else {
            $publishedAt = null;
        }

        return [
            'youtube_id' => $channelId,
            'title' => $title,
            'description' => $description,
            'thumbnail_url' => is_string($thumbnailUrl) ? $thumbnailUrl : null,
            'custom_url' => is_string($customUrl) && trim($customUrl) !== '' ? trim($customUrl) : null,
            'banner_url' => is_string($bannerUrl) && trim($bannerUrl) !== '' ? trim($bannerUrl) : null,
            'url' => 'https://www.youtube.com/channel/'.$channelId,
            'published_at' => $publishedAt,
            'video_count' => $this->integerOrNull($statistics['videoCount'] ?? null),
            'view_count' => $this->integerOrNull($statistics['viewCount'] ?? null),
            'subscribers_count' => $this->integerOrNull($statistics['subscriberCount'] ?? null),
            'comment_count' => $this->integerOrNull($statistics['commentCount'] ?? null),
        ];
    }

    /**
     * @return array<int, string>|null
     */
    private function mapTags(mixed $tags): ?array
    {
        if (! is_array($tags)) {
            return null;
        }

        $normalized = [];

        foreach ($tags as $tag) {
            if (! is_string($tag)) {
                continue;
            }

            $tag = trim($tag);

            if ($tag !== '') {
                $normalized[] = $tag;
            }
        }

        return $normalized === [] ? null : array_values($normalized);
    }

    private function integerOrNull(mixed $value): ?int
    {
        if (! is_numeric($value)) {
            return null;
        }

        return (int) $value;
    }

    private function isShortVideo(string $title, ?string $description, ?string $duration): bool
    {
        $seconds = $this->durationInSeconds($duration);

        if ($seconds !== null && $seconds <= self::SHORTS_MAX_DURATION_IN_SECONDS) {
            return true;
        }

        $searchableText = Str::lower($title.' '.($description ?? ''));

        return str_contains($searchableText, '#shorts');
    }

    private function durationInSeconds(?string $duration): ?int
    {
        if (! is_string($duration) || trim($duration) === '') {
            return null;
        }

        if (preg_match('/^P(?:(\d+)D)?(?:T(?:(\d+)H)?(?:(\d+)M)?(?:(\d+)S)?)?$/', $duration, $matches) !== 1) {
            return null;
        }

        $days = (int) ($matches[1] ?? 0);
        $hours = (int) ($matches[2] ?? 0);
        $minutes = (int) ($matches[3] ?? 0);
        $seconds = (int) ($matches[4] ?? 0);

        return $days * 86400 + $hours * 3600 + $minutes * 60 + $seconds;
    }

    /**
     * @return array{type: 'id'|'handle'|'username'|'custom', value: string}|null
     */
    private function parseChannelReference(string $query): ?array
    {
        $urlPattern = '/^(?:https?:\/\/)?(?:www\.|m\.)?youtube\.com\/(?:channel\/([A-Za-z0-9_-]+)|@([A-Za-z0-9._-]+)|c\/([A-Za-z0-9._-]+)|user\/([A-Za-z0-9._-]+))(?:\/.*)?(?:\?.*)?$/i';

        if (preg_match($urlPattern, $query, $matches) === 1) {
            if ($matches[1] !== '') {
                return ['type' => 'id', 'value' => $matches[1]];
            }

            if ($matches[2] !== '') {
                return ['type' => 'handle', 'value' => $matches[2]];
            }

            if ($matches[3] !== '') {
                return ['type' => 'custom', 'value' => $matches[3]];
            }

            return ['type' => 'username', 'value' => $matches[4]];
        }

        if (preg_match('/^@([A-Za-z0-9._-]+)$/', $query, $matches) === 1) {
            return ['type' => 'handle', 'value' => $matches[1]];
        }

        return null;
    }

    /**
     * @param  array<string, mixed>  $query
     * @return array<int, mixed>
     */
    private function request(string $path, array $query): array
    {
        try {
            $items = $this->client()
                ->get(self::API_URL.$path, [
                    ...$query,
                    'key' => $this->apiKey(),
                ])
                ->throw()
                ->json('items', []);
        } catch (ConnectionException|RequestException $exception) {
            throw new YouTubeException(__('Unable to reach YouTube. Please try again later.'), previous: $exception);
        }

        return is_array($items) ? array_values($items) : [];
    }

    private function client(): PendingRequest
    {
        return Http::connectTimeout(3)
            ->timeout(5)
            ->acceptJson();
    }

    private function apiKey(): string
    {
        $key = config('services.youtube.key');

        if (! is_string($key) || trim($key) === '') {
            throw new YouTubeException(__('The YouTube API key is not configured.'));
        }

        return $key;
    }
}
