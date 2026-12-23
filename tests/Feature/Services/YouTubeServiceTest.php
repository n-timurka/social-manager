<?php

namespace Tests\Feature\Services;

use App\Services\YouTubeException;
use App\Services\YouTubeService;
use Illuminate\Http\Client\Request;
use Illuminate\Support\Facades\Http;
use PHPUnit\Framework\Attributes\DataProvider;
use Tests\TestCase;

class YouTubeServiceTest extends TestCase
{
    public function test_search_maps_channel_results_from_the_youtube_api(): void
    {
        config()->set('services.youtube.key', 'test-key');
        Http::preventStrayRequests();
        Http::fake([
            'https://www.googleapis.com/youtube/v3/search*' => Http::response([
                'items' => [
                    [
                        'id' => ['channelId' => 'UC1234567890abcdefghijkl'],
                        'snippet' => [
                            'title' => 'Laravel',
                            'description' => 'The Laravel framework channel.',
                            'thumbnails' => [
                                'high' => ['url' => 'https://i.ytimg.com/high.jpg'],
                            ],
                        ],
                    ],
                    [
                        'id' => ['channelId' => 'UCabcdefghijklmnopqrstuv'],
                        'snippet' => [
                            'title' => 'Another Channel',
                            'description' => '',
                            'thumbnails' => [
                                'default' => ['url' => 'https://i.ytimg.com/default.jpg'],
                            ],
                        ],
                    ],
                    [
                        'id' => ['videoId' => 'not-a-channel'],
                        'snippet' => ['title' => 'Not a channel'],
                    ],
                ],
            ]),
        ]);

        $channels = (new YouTubeService)->search('Laravel');

        $this->assertSame([
            [
                'youtube_id' => 'UC1234567890abcdefghijkl',
                'title' => 'Laravel',
                'description' => 'The Laravel framework channel.',
                'thumbnail_url' => 'https://i.ytimg.com/high.jpg',
                'url' => 'https://www.youtube.com/channel/UC1234567890abcdefghijkl',
            ],
            [
                'youtube_id' => 'UCabcdefghijklmnopqrstuv',
                'title' => 'Another Channel',
                'description' => null,
                'thumbnail_url' => 'https://i.ytimg.com/default.jpg',
                'url' => 'https://www.youtube.com/channel/UCabcdefghijklmnopqrstuv',
            ],
        ], $channels->all());

        Http::assertSent(fn (Request $request): bool => str_starts_with($request->url(), 'https://www.googleapis.com/youtube/v3/search?')
            && $request->data() === [
                'part' => 'snippet',
                'type' => 'channel',
                'q' => 'Laravel',
                'maxResults' => 10,
                'key' => 'test-key',
            ]);
    }

    /**
     * @return array<string, array{string, 'channels'|'search', array<string, string>}>
     */
    public static function channelReferences(): array
    {
        return [
            'channel url' => [
                'https://www.youtube.com/channel/UC1234567890abcdefghijkl',
                'channels',
                ['id' => 'UC1234567890abcdefghijkl'],
            ],
            'handle url' => [
                'https://www.youtube.com/@LaravelPHP',
                'channels',
                ['forHandle' => 'LaravelPHP'],
            ],
            'username url' => [
                'https://www.youtube.com/user/laravel',
                'channels',
                ['forUsername' => 'laravel'],
            ],
            'custom url' => [
                'https://www.youtube.com/c/LaravelPHP',
                'search',
                ['q' => 'LaravelPHP'],
            ],
            'handle' => [
                '@LaravelPHP',
                'channels',
                ['forHandle' => 'LaravelPHP'],
            ],
        ];
    }

    /**
     * @param  'channels'|'search'  $endpoint
     * @param  array<string, string>  $expectedParameters
     */
    #[DataProvider('channelReferences')]
    public function test_search_resolves_a_channel_reference(string $query, string $endpoint, array $expectedParameters): void
    {
        config()->set('services.youtube.key', 'test-key');
        Http::preventStrayRequests();

        $snippet = [
            'title' => 'Laravel',
            'description' => 'The Laravel framework channel.',
            'thumbnails' => ['high' => ['url' => 'https://i.ytimg.com/high.jpg']],
        ];

        $item = $endpoint === 'channels'
            ? ['id' => 'UC1234567890abcdefghijkl', 'snippet' => $snippet]
            : ['id' => ['channelId' => 'UC1234567890abcdefghijkl'], 'snippet' => $snippet];

        Http::fake([
            'https://www.googleapis.com/youtube/v3/'.$endpoint.'*' => Http::response(['items' => [$item]]),
        ]);

        $channels = (new YouTubeService)->search($query);

        $this->assertSame('UC1234567890abcdefghijkl', $channels->first()['youtube_id'] ?? null);

        Http::assertSent(function (Request $request) use ($endpoint, $expectedParameters): bool {
            $expectedQuery = $endpoint === 'channels'
                ? ['part' => 'snippet', ...$expectedParameters, 'key' => 'test-key']
                : [
                    'part' => 'snippet',
                    'type' => 'channel',
                    ...$expectedParameters,
                    'maxResults' => 10,
                    'key' => 'test-key',
                ];

            return str_starts_with($request->url(), 'https://www.googleapis.com/youtube/v3/'.$endpoint.'?')
                && $request->data() === $expectedQuery;
        });
    }

    public function test_find_returns_channel_details_for_a_channel_id(): void
    {
        config()->set('services.youtube.key', 'test-key');
        Http::preventStrayRequests();
        Http::fake([
            'https://www.googleapis.com/youtube/v3/channels*' => Http::response([
                'items' => [
                    [
                        'id' => 'UC1234567890abcdefghijkl',
                        'snippet' => [
                            'title' => 'Laravel',
                            'description' => str_repeat('a', 300),
                            'thumbnails' => [
                                'medium' => ['url' => 'https://i.ytimg.com/medium.jpg'],
                            ],
                        ],
                    ],
                ],
            ]),
        ]);

        $channel = (new YouTubeService)->find('UC1234567890abcdefghijkl');

        $this->assertSame([
            'youtube_id' => 'UC1234567890abcdefghijkl',
            'title' => 'Laravel',
            'description' => str_repeat('a', 255),
            'thumbnail_url' => 'https://i.ytimg.com/medium.jpg',
            'url' => 'https://www.youtube.com/channel/UC1234567890abcdefghijkl',
        ], $channel);

        Http::assertSent(fn (Request $request): bool => str_starts_with($request->url(), 'https://www.googleapis.com/youtube/v3/channels?')
            && $request->data() === [
                'part' => 'snippet',
                'id' => 'UC1234567890abcdefghijkl',
                'key' => 'test-key',
            ]);
    }

    public function test_videos_maps_video_results_from_the_youtube_api(): void
    {
        config()->set('services.youtube.key', 'test-key');
        Http::preventStrayRequests();
        Http::fake([
            'https://www.googleapis.com/youtube/v3/search*' => Http::response([
                'items' => [
                    ['id' => ['videoId' => 'video000001']],
                    ['id' => ['videoId' => 'video000002']],
                    ['id' => ['channelId' => 'not-a-video']],
                ],
            ]),
            'https://www.googleapis.com/youtube/v3/videos*' => Http::response([
                'items' => [
                    [
                        'id' => 'video000001',
                        'snippet' => [
                            'title' => 'Laravel 13 is here',
                            'description' => 'What is new in Laravel 13.',
                            'thumbnails' => [
                                'maxres' => ['url' => 'https://i.ytimg.com/vi/video000001/maxres.jpg'],
                            ],
                            'publishedAt' => '2026-01-10T12:00:00Z',
                        ],
                        'contentDetails' => ['duration' => 'PT12M34S'],
                        'status' => ['embeddable' => true],
                    ],
                    [
                        'id' => 'video000002',
                        'snippet' => [
                            'title' => '',
                            'description' => '',
                            'thumbnails' => [
                                'default' => ['url' => 'https://i.ytimg.com/vi/video000002/default.jpg'],
                            ],
                        ],
                        'contentDetails' => [],
                        'status' => ['embeddable' => false],
                    ],
                ],
            ]),
        ]);

        $videos = (new YouTubeService)->videos('UC1234567890abcdefghijkl');

        $this->assertSame([
            [
                'youtube_id' => 'video000001',
                'title' => 'Laravel 13 is here',
                'description' => 'What is new in Laravel 13.',
                'thumbnail_url' => 'https://i.ytimg.com/vi/video000001/maxres.jpg',
                'url' => 'https://www.youtube.com/watch?v=video000001',
                'duration' => 'PT12M34S',
                'is_embeddable' => true,
                'published_at' => '2026-01-10T12:00:00+00:00',
            ],
            [
                'youtube_id' => 'video000002',
                'title' => 'video000002',
                'description' => null,
                'thumbnail_url' => 'https://i.ytimg.com/vi/video000002/default.jpg',
                'url' => 'https://www.youtube.com/watch?v=video000002',
                'duration' => null,
                'is_embeddable' => false,
                'published_at' => null,
            ],
        ], $videos->all());

        Http::assertSent(fn (Request $request): bool => str_starts_with($request->url(), 'https://www.googleapis.com/youtube/v3/search?')
            && $request->data() === [
                'part' => 'snippet',
                'type' => 'video',
                'channelId' => 'UC1234567890abcdefghijkl',
                'order' => 'date',
                'maxResults' => 50,
                'key' => 'test-key',
            ]);
        Http::assertSent(fn (Request $request): bool => str_starts_with($request->url(), 'https://www.googleapis.com/youtube/v3/videos?')
            && $request->data() === [
                'part' => 'snippet,contentDetails,status',
                'id' => 'video000001,video000002',
                'key' => 'test-key',
            ]);
    }

    public function test_videos_returns_an_empty_collection_when_the_channel_has_no_videos(): void
    {
        config()->set('services.youtube.key', 'test-key');
        Http::preventStrayRequests();
        Http::fake([
            'https://www.googleapis.com/youtube/v3/search*' => Http::response(['items' => []]),
        ]);

        $videos = (new YouTubeService)->videos('UC1234567890abcdefghijkl');

        $this->assertCount(0, $videos);
        Http::assertNotSent(fn (Request $request): bool => str_starts_with($request->url(), 'https://www.googleapis.com/youtube/v3/videos?'));
    }

    public function test_videos_returns_an_empty_collection_for_a_blank_channel_id(): void
    {
        config()->set('services.youtube.key', 'test-key');
        Http::preventStrayRequests();

        $videos = (new YouTubeService)->videos('   ');

        $this->assertCount(0, $videos);
        Http::assertNothingSent();
    }

    public function test_videos_throws_youtube_exception_when_api_request_fails(): void
    {
        config()->set('services.youtube.key', 'test-key');
        Http::preventStrayRequests();
        Http::fake([
            'https://www.googleapis.com/youtube/v3/search*' => Http::response(['error' => ['message' => 'Quota exceeded']], 403),
        ]);

        $this->expectException(YouTubeException::class);
        $this->expectExceptionMessage('Unable to reach YouTube. Please try again later.');

        (new YouTubeService)->videos('UC1234567890abcdefghijkl');
    }

    public function test_find_returns_null_when_channel_is_not_found(): void
    {
        config()->set('services.youtube.key', 'test-key');
        Http::preventStrayRequests();
        Http::fake([
            'https://www.googleapis.com/youtube/v3/channels*' => Http::response(['items' => []]),
        ]);

        $channel = (new YouTubeService)->find('UCmissing');

        $this->assertNull($channel);
    }

    public function test_search_returns_an_empty_collection_for_a_blank_query(): void
    {
        config()->set('services.youtube.key', 'test-key');
        Http::preventStrayRequests();

        $channels = (new YouTubeService)->search('   ');

        $this->assertCount(0, $channels);
        Http::assertNothingSent();
    }

    public function test_search_throws_youtube_exception_when_api_request_fails(): void
    {
        config()->set('services.youtube.key', 'test-key');
        Http::preventStrayRequests();
        Http::fake([
            'https://www.googleapis.com/youtube/v3/search*' => Http::response(['error' => ['message' => 'Quota exceeded']], 403),
        ]);

        $this->expectException(YouTubeException::class);
        $this->expectExceptionMessage('Unable to reach YouTube. Please try again later.');

        (new YouTubeService)->search('Laravel');
    }

    public function test_search_throws_youtube_exception_when_connection_fails(): void
    {
        config()->set('services.youtube.key', 'test-key');
        Http::preventStrayRequests();
        Http::fake([
            'https://www.googleapis.com/youtube/v3/search*' => Http::failedConnection(),
        ]);

        $this->expectException(YouTubeException::class);
        $this->expectExceptionMessage('Unable to reach YouTube. Please try again later.');

        (new YouTubeService)->search('Laravel');
    }

    public function test_search_throws_youtube_exception_when_api_key_is_not_configured(): void
    {
        config()->set('services.youtube.key', '');
        Http::preventStrayRequests();

        $this->expectException(YouTubeException::class);
        $this->expectExceptionMessage('The YouTube API key is not configured.');

        (new YouTubeService)->search('Laravel');
    }
}
