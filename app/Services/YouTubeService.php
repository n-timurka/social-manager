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

    /**
     * Search YouTube channels by name, title, handle, or URL.
     *
     * @return Collection<int, array{youtube_id: string, title: string, description: string|null, thumbnail_url: string|null, url: string}>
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
     * Fetch recent videos for a channel, including duration and embeddability.
     *
     * @return Collection<int, array{youtube_id: string, title: string, description: string|null, thumbnail_url: string|null, url: string, duration: string|null, is_embeddable: bool, published_at: string|null}>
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
            'part' => 'snippet,contentDetails,status',
            'id' => implode(',', array_values(array_unique($videoIds))),
        ]);

        /** @var array<int, array{youtube_id: string, title: string, description: string|null, thumbnail_url: string|null, url: string, duration: string|null, is_embeddable: bool, published_at: string|null}> $videos */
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
     * @return array{youtube_id: string, title: string, description: string|null, thumbnail_url: string|null, url: string}|null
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
     * @return Collection<int, array{youtube_id: string, title: string, description: string|null, thumbnail_url: string|null, url: string}>
     */
    private function searchChannels(string $query): Collection
    {
        $items = $this->request('/search', [
            'part' => 'snippet',
            'type' => 'channel',
            'q' => $query,
            'maxResults' => self::RESULTS_PER_PAGE,
        ]);

        /** @var array<int, array{youtube_id: string, title: string, description: string|null, thumbnail_url: string|null, url: string}> $channels */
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
     * @return Collection<int, array{youtube_id: string, title: string, description: string|null, thumbnail_url: string|null, url: string}>
     */
    private function fetchChannels(array $query): Collection
    {
        $items = $this->request('/channels', [
            'part' => 'snippet',
            ...$query,
        ]);

        /** @var array<int, array{youtube_id: string, title: string, description: string|null, thumbnail_url: string|null, url: string}> $channels */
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

            $channels[] = $this->mapChannel($channelId, $snippet);
        }

        return collect($channels);
    }

    /**
     * @param  array<mixed>  $snippet
     * @param  array<mixed>  $item
     * @return array{youtube_id: string, title: string, description: string|null, thumbnail_url: string|null, url: string, duration: string|null, is_embeddable: bool, published_at: string|null}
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
        $publishedAt = $snippet['publishedAt'] ?? null;

        if (is_string($publishedAt) && trim($publishedAt) !== '') {
            $publishedAt = Carbon::parse($publishedAt)->toIso8601String();
        } else {
            $publishedAt = null;
        }

        return [
            'youtube_id' => $videoId,
            'title' => $title,
            'description' => $description,
            'thumbnail_url' => is_string($thumbnailUrl) ? $thumbnailUrl : null,
            'url' => 'https://www.youtube.com/watch?v='.$videoId,
            'duration' => is_string($duration) ? $duration : null,
            'is_embeddable' => (bool) data_get($item, 'status.embeddable', false),
            'published_at' => $publishedAt,
        ];
    }

    /**
     * @param  array<mixed>  $snippet
     * @return array{youtube_id: string, title: string, description: string|null, thumbnail_url: string|null, url: string}
     */
    private function mapChannel(string $channelId, array $snippet): array
    {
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

        return [
            'youtube_id' => $channelId,
            'title' => $title,
            'description' => $description,
            'thumbnail_url' => is_string($thumbnailUrl) ? $thumbnailUrl : null,
            'url' => 'https://www.youtube.com/channel/'.$channelId,
        ];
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
