<?php

namespace Tests\Feature\Channels;

use App\Models\Channel;
use App\Models\User;
use App\Models\Video;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Http\Client\Request;
use Illuminate\Support\Facades\Http;
use PHPUnit\Framework\Attributes\DataProvider;
use Tests\TestCase;

class ChannelRefreshTest extends TestCase
{
    use RefreshDatabase;

    /**
     * @return array<string, array{string}>
     */
    public static function refreshRoutes(): array
    {
        return [
            'refresh data' => ['youtube.channels.refresh-data'],
            'refresh videos' => ['youtube.channels.refresh-videos'],
        ];
    }

    #[DataProvider('refreshRoutes')]
    public function test_guests_are_redirected_to_the_login_page(string $routeName): void
    {
        $channel = Channel::factory()->create();

        $response = $this->post(route($routeName, $channel));

        $response->assertRedirect(route('login'));
    }

    #[DataProvider('refreshRoutes')]
    public function test_users_cannot_refresh_a_channel_they_have_not_added(string $routeName): void
    {
        config()->set('services.youtube.key', 'test-key');
        Http::preventStrayRequests();
        $user = User::factory()->create();
        $otherUser = User::factory()->create();
        $channel = Channel::factory()->create();
        $otherUser->channels()->attach($channel);

        $response = $this->actingAs($user)
            ->from(route('youtube.index'))
            ->post(route($routeName, $channel));

        $response->assertNotFound();
        Http::assertNothingSent();
    }

    public function test_refresh_data_updates_only_the_channel_details_from_youtube(): void
    {
        $this->freezeTime();
        config()->set('services.youtube.key', 'test-key');
        Http::preventStrayRequests();
        Http::fake([
            'https://www.googleapis.com/youtube/v3/channels*' => Http::response([
                'items' => [
                    [
                        'id' => 'UC1234567890abcdefghijkl',
                        'snippet' => [
                            'title' => 'Laravel Updated',
                            'description' => 'Updated channel description.',
                            'customUrl' => '@laravelphp',
                            'publishedAt' => '2011-05-01T00:00:00Z',
                            'thumbnails' => [
                                'high' => ['url' => 'https://i.ytimg.com/high-new.jpg'],
                            ],
                        ],
                        'brandingSettings' => [
                            'image' => [
                                'bannerExternalUrl' => 'https://yt3.googleusercontent.com/banner-new.jpg',
                            ],
                        ],
                        'statistics' => [
                            'videoCount' => '2100',
                            'viewCount' => '200000000',
                            'subscriberCount' => '300000',
                            'commentCount' => '5000',
                        ],
                    ],
                ],
            ]),
        ]);
        $user = User::factory()->create();
        $channel = Channel::factory()->create([
            'youtube_id' => 'UC1234567890abcdefghijkl',
            'title' => 'Laravel',
            'synced_at' => now()->subDays(5),
        ]);
        $user->channels()->attach($channel);
        $existingVideo = Video::factory()->for($channel)->create([
            'youtube_id' => 'video000001',
            'title' => 'Existing video',
            'synced_at' => now()->subDays(5),
        ]);
        $originalVideoSyncedAt = $existingVideo->synced_at?->toIso8601String();

        $response = $this->actingAs($user)
            ->from(route('youtube.channels.show', $channel))
            ->post(route('youtube.channels.refresh-data', $channel));

        $response->assertRedirect(route('youtube.channels.show', $channel));
        $response->assertInertiaFlash('toast', [
            'type' => 'success',
            'message' => 'Channel data refreshed.',
        ]);

        $channel->refresh();
        $this->assertSame('Laravel Updated', $channel->title);
        $this->assertSame('Updated channel description.', $channel->description);
        $this->assertSame('https://i.ytimg.com/high-new.jpg', $channel->thumbnail_url);
        $this->assertSame('@laravelphp', $channel->custom_url);
        $this->assertSame('https://yt3.googleusercontent.com/banner-new.jpg', $channel->banner_url);
        $this->assertSame('2011-05-01T00:00:00+00:00', $channel->published_at?->toIso8601String());
        $this->assertSame(2100, $channel->video_count);
        $this->assertSame(200000000, $channel->view_count);
        $this->assertSame(300000, $channel->subscribers_count);
        $this->assertSame(5000, $channel->comment_count);
        $this->assertSame(now()->toIso8601String(), $channel->synced_at?->toIso8601String());

        $this->assertSame('Existing video', $existingVideo->refresh()->title);
        $this->assertSame($originalVideoSyncedAt, $existingVideo->synced_at?->toIso8601String());
        $this->assertDatabaseCount('videos', 1);

        Http::assertSent(fn (Request $request): bool => str_starts_with($request->url(), 'https://www.googleapis.com/youtube/v3/channels?')
            && $request->data() === [
                'part' => 'snippet,brandingSettings,statistics',
                'id' => 'UC1234567890abcdefghijkl',
                'key' => 'test-key',
            ]);
        Http::assertNotSent(fn (Request $request): bool => str_starts_with($request->url(), 'https://www.googleapis.com/youtube/v3/search?')
            || str_starts_with($request->url(), 'https://www.googleapis.com/youtube/v3/videos?'));
    }

    public function test_refresh_videos_updates_the_channel_videos_from_youtube_and_marks_shorts(): void
    {
        $this->freezeTime();
        config()->set('services.youtube.key', 'test-key');
        Http::preventStrayRequests();
        Http::fake([
            'https://www.googleapis.com/youtube/v3/search*' => Http::response([
                'items' => [
                    ['id' => ['videoId' => 'video000001']],
                    ['id' => ['videoId' => 'video000002']],
                    ['id' => ['videoId' => 'video000003']],
                    ['id' => ['channelId' => 'not-a-video']],
                ],
            ]),
            'https://www.googleapis.com/youtube/v3/videos*' => Http::response([
                'items' => [
                    [
                        'id' => 'video000001',
                        'snippet' => [
                            'title' => 'Updated Video One',
                            'description' => 'Updated video description.',
                            'tags' => ['Laravel', 'PHP'],
                            'thumbnails' => [
                                'maxres' => ['url' => 'https://i.ytimg.com/vi/video000001/maxres.jpg'],
                            ],
                            'publishedAt' => '2026-01-10T12:00:00Z',
                        ],
                        'contentDetails' => ['duration' => 'PT12M34S'],
                        'statistics' => [
                            'viewCount' => '150000',
                            'likeCount' => '12000',
                            'dislikeCount' => '45',
                            'commentCount' => '340',
                        ],
                        'status' => ['embeddable' => true],
                    ],
                    [
                        'id' => 'video000002',
                        'snippet' => [
                            'title' => 'New Video Two',
                            'description' => '',
                            'thumbnails' => [
                                'default' => ['url' => 'https://i.ytimg.com/vi/video000002/default.jpg'],
                            ],
                            'publishedAt' => '2026-01-09T08:30:00Z',
                        ],
                        'contentDetails' => ['duration' => 'PT5M'],
                        'status' => ['embeddable' => false],
                    ],
                    [
                        'id' => 'video000003',
                        'snippet' => [
                            'title' => 'New Short',
                            'description' => '',
                            'thumbnails' => [
                                'high' => ['url' => 'https://i.ytimg.com/vi/video000003/high.jpg'],
                            ],
                            'publishedAt' => '2026-01-11T09:00:00Z',
                        ],
                        'contentDetails' => ['duration' => 'PT45S'],
                        'statistics' => [
                            'viewCount' => '9000',
                            'likeCount' => '700',
                            'commentCount' => '12',
                        ],
                        'status' => ['embeddable' => true],
                    ],
                ],
            ]),
        ]);
        $user = User::factory()->create();
        $channel = Channel::factory()->create([
            'youtube_id' => 'UC1234567890abcdefghijkl',
            'title' => 'Laravel',
            'synced_at' => now()->subDays(5),
        ]);
        $user->channels()->attach($channel);
        $existingVideo = Video::factory()->for($channel)->create([
            'youtube_id' => 'video000001',
            'title' => 'Old title',
            'synced_at' => now()->subDays(5),
        ]);
        $originalChannelSyncedAt = $channel->synced_at?->toIso8601String();

        $response = $this->actingAs($user)
            ->from(route('youtube.channels.show', $channel))
            ->post(route('youtube.channels.refresh-videos', $channel));

        $response->assertRedirect(route('youtube.channels.show', $channel));
        $response->assertInertiaFlash('toast', [
            'type' => 'success',
            'message' => 'Videos refreshed.',
        ]);

        $this->assertSame('Laravel', $channel->refresh()->title);
        $this->assertSame($originalChannelSyncedAt, $channel->synced_at?->toIso8601String());

        $existingVideo->refresh();
        $this->assertSame('Updated Video One', $existingVideo->title);
        $this->assertSame('Updated video description.', $existingVideo->description);
        $this->assertSame('https://i.ytimg.com/vi/video000001/maxres.jpg', $existingVideo->thumbnail_url);
        $this->assertSame('PT12M34S', $existingVideo->duration);
        $this->assertSame(['Laravel', 'PHP'], $existingVideo->tags);
        $this->assertSame(150000, $existingVideo->view_count);
        $this->assertSame(12000, $existingVideo->like_count);
        $this->assertSame(45, $existingVideo->dislike_count);
        $this->assertSame(340, $existingVideo->comment_count);
        $this->assertFalse($existingVideo->is_short);
        $this->assertTrue($existingVideo->is_embeddable);
        $this->assertSame('https://www.youtube.com/watch?v=video000001', $existingVideo->url);
        $this->assertSame('2026-01-10T12:00:00+00:00', $existingVideo->published_at?->toIso8601String());
        $this->assertSame(now()->toIso8601String(), $existingVideo->synced_at?->toIso8601String());

        $newVideo = Video::query()->where('youtube_id', 'video000002')->first();
        $this->assertNotNull($newVideo);
        $this->assertSame($channel->id, $newVideo->channel_id);
        $this->assertSame('New Video Two', $newVideo->title);
        $this->assertNull($newVideo->description);
        $this->assertNull($newVideo->tags);
        $this->assertNull($newVideo->view_count);
        $this->assertSame('https://i.ytimg.com/vi/video000002/default.jpg', $newVideo->thumbnail_url);
        $this->assertSame('https://www.youtube.com/watch?v=video000002', $newVideo->url);
        $this->assertSame('PT5M', $newVideo->duration);
        $this->assertFalse($newVideo->is_short);
        $this->assertFalse($newVideo->is_embeddable);
        $this->assertSame('2026-01-09T08:30:00+00:00', $newVideo->published_at?->toIso8601String());
        $this->assertSame(now()->toIso8601String(), $newVideo->synced_at?->toIso8601String());

        $shortVideo = Video::query()->where('youtube_id', 'video000003')->first();
        $this->assertNotNull($shortVideo);
        $this->assertTrue($shortVideo->is_short);
        $this->assertSame(9000, $shortVideo->view_count);
        $this->assertSame(700, $shortVideo->like_count);
        $this->assertNull($shortVideo->dislike_count);
        $this->assertSame(12, $shortVideo->comment_count);
        $this->assertDatabaseCount('videos', 3);

        Http::assertNotSent(fn (Request $request): bool => str_starts_with($request->url(), 'https://www.googleapis.com/youtube/v3/channels?'));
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
                'part' => 'snippet,contentDetails,statistics,status',
                'id' => 'video000001,video000002,video000003',
                'key' => 'test-key',
            ]);
    }

    public function test_refresh_data_flashes_an_error_when_the_channel_is_not_found(): void
    {
        config()->set('services.youtube.key', 'test-key');
        Http::preventStrayRequests();
        Http::fake([
            'https://www.googleapis.com/youtube/v3/channels*' => Http::response(['items' => []]),
        ]);
        $user = User::factory()->create();
        $channel = Channel::factory()->create(['synced_at' => now()->subDay()]);
        $user->channels()->attach($channel);
        $originalSyncedAt = $channel->synced_at?->toIso8601String();

        $response = $this->actingAs($user)
            ->from(route('youtube.index'))
            ->post(route('youtube.channels.refresh-data', $channel));

        $response->assertRedirect(route('youtube.index'));
        $response->assertInertiaFlash('toast', [
            'type' => 'error',
            'message' => 'That YouTube channel could not be found.',
        ]);
        $this->assertSame($originalSyncedAt, $channel->refresh()->synced_at?->toIso8601String());
        $this->assertDatabaseCount('videos', 0);
    }

    public function test_refresh_data_flashes_an_error_when_youtube_request_fails(): void
    {
        config()->set('services.youtube.key', 'test-key');
        Http::preventStrayRequests();
        Http::fake([
            'https://www.googleapis.com/youtube/v3/channels*' => Http::response(['error' => ['message' => 'Quota exceeded']], 403),
        ]);
        $user = User::factory()->create();
        $channel = Channel::factory()->create(['synced_at' => now()->subDay()]);
        $user->channels()->attach($channel);
        $originalSyncedAt = $channel->synced_at?->toIso8601String();

        $response = $this->actingAs($user)
            ->from(route('youtube.index'))
            ->post(route('youtube.channels.refresh-data', $channel));

        $response->assertRedirect(route('youtube.index'));
        $response->assertInertiaFlash('toast', [
            'type' => 'error',
            'message' => 'Unable to reach YouTube. Please try again later.',
        ]);
        $this->assertSame($originalSyncedAt, $channel->refresh()->synced_at?->toIso8601String());
        $this->assertDatabaseCount('videos', 0);
    }

    public function test_refresh_videos_flashes_an_error_when_youtube_request_fails(): void
    {
        config()->set('services.youtube.key', 'test-key');
        Http::preventStrayRequests();
        Http::fake([
            'https://www.googleapis.com/youtube/v3/search*' => Http::response(['error' => ['message' => 'Quota exceeded']], 403),
        ]);
        $user = User::factory()->create();
        $channel = Channel::factory()->create(['synced_at' => now()->subDay()]);
        $user->channels()->attach($channel);

        $response = $this->actingAs($user)
            ->from(route('youtube.index'))
            ->post(route('youtube.channels.refresh-videos', $channel));

        $response->assertRedirect(route('youtube.index'));
        $response->assertInertiaFlash('toast', [
            'type' => 'error',
            'message' => 'Unable to reach YouTube. Please try again later.',
        ]);
        $this->assertDatabaseCount('videos', 0);
    }
}
