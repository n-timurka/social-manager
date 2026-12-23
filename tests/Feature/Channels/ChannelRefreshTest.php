<?php

namespace Tests\Feature\Channels;

use App\Models\Channel;
use App\Models\User;
use App\Models\Video;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Http\Client\Request;
use Illuminate\Support\Facades\Http;
use Tests\TestCase;

class ChannelRefreshTest extends TestCase
{
    use RefreshDatabase;

    public function test_guests_are_redirected_to_the_login_page(): void
    {
        $channel = Channel::factory()->create();

        $response = $this->post(route('youtube.channels.refresh', $channel));

        $response->assertRedirect(route('login'));
    }

    public function test_users_cannot_refresh_a_channel_they_have_not_added(): void
    {
        config()->set('services.youtube.key', 'test-key');
        Http::preventStrayRequests();
        $user = User::factory()->create();
        $otherUser = User::factory()->create();
        $channel = Channel::factory()->create();
        $otherUser->channels()->attach($channel);

        $response = $this->actingAs($user)
            ->from(route('youtube.index'))
            ->post(route('youtube.channels.refresh', $channel));

        $response->assertNotFound();
        Http::assertNothingSent();
    }

    public function test_refresh_updates_the_channel_and_its_videos_from_youtube(): void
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
                            'thumbnails' => [
                                'high' => ['url' => 'https://i.ytimg.com/high-new.jpg'],
                            ],
                        ],
                    ],
                ],
            ]),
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
                            'title' => 'Updated Video One',
                            'description' => 'Updated video description.',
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

        $response = $this->actingAs($user)
            ->from(route('youtube.channels.show', $channel))
            ->post(route('youtube.channels.refresh', $channel));

        $response->assertRedirect(route('youtube.channels.show', $channel));
        $response->assertInertiaFlash('toast', [
            'type' => 'success',
            'message' => 'Channel refreshed.',
        ]);

        $channel->refresh();
        $this->assertSame('Laravel Updated', $channel->title);
        $this->assertSame('Updated channel description.', $channel->description);
        $this->assertSame('https://i.ytimg.com/high-new.jpg', $channel->thumbnail_url);
        $this->assertSame(now()->toIso8601String(), $channel->synced_at?->toIso8601String());

        $existingVideo->refresh();
        $this->assertSame('Updated Video One', $existingVideo->title);
        $this->assertSame('Updated video description.', $existingVideo->description);
        $this->assertSame('https://i.ytimg.com/vi/video000001/maxres.jpg', $existingVideo->thumbnail_url);
        $this->assertSame('PT12M34S', $existingVideo->duration);
        $this->assertTrue($existingVideo->is_embeddable);
        $this->assertSame('2026-01-10T12:00:00+00:00', $existingVideo->published_at?->toIso8601String());
        $this->assertSame(now()->toIso8601String(), $existingVideo->synced_at?->toIso8601String());

        $newVideo = Video::query()->where('youtube_id', 'video000002')->first();
        $this->assertNotNull($newVideo);
        $this->assertSame($channel->id, $newVideo->channel_id);
        $this->assertSame('New Video Two', $newVideo->title);
        $this->assertNull($newVideo->description);
        $this->assertSame('https://i.ytimg.com/vi/video000002/default.jpg', $newVideo->thumbnail_url);
        $this->assertSame('https://www.youtube.com/watch?v=video000002', $newVideo->url);
        $this->assertSame('PT5M', $newVideo->duration);
        $this->assertFalse($newVideo->is_embeddable);
        $this->assertSame('2026-01-09T08:30:00+00:00', $newVideo->published_at?->toIso8601String());
        $this->assertSame(now()->toIso8601String(), $newVideo->synced_at?->toIso8601String());
        $this->assertDatabaseCount('videos', 2);

        Http::assertSent(fn (Request $request): bool => str_starts_with($request->url(), 'https://www.googleapis.com/youtube/v3/channels?')
            && $request->data() === [
                'part' => 'snippet',
                'id' => 'UC1234567890abcdefghijkl',
                'key' => 'test-key',
            ]);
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

    public function test_refresh_flashes_an_error_when_the_channel_is_not_found(): void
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
            ->post(route('youtube.channels.refresh', $channel));

        $response->assertRedirect(route('youtube.index'));
        $response->assertInertiaFlash('toast', [
            'type' => 'error',
            'message' => 'That YouTube channel could not be found.',
        ]);
        $this->assertSame($originalSyncedAt, $channel->refresh()->synced_at?->toIso8601String());
        $this->assertDatabaseCount('videos', 0);
        Http::assertNotSent(fn (Request $request): bool => str_starts_with($request->url(), 'https://www.googleapis.com/youtube/v3/search?'));
    }

    public function test_refresh_flashes_an_error_when_youtube_request_fails(): void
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
            ->post(route('youtube.channels.refresh', $channel));

        $response->assertRedirect(route('youtube.index'));
        $response->assertInertiaFlash('toast', [
            'type' => 'error',
            'message' => 'Unable to reach YouTube. Please try again later.',
        ]);
        $this->assertSame($originalSyncedAt, $channel->refresh()->synced_at?->toIso8601String());
        $this->assertDatabaseCount('videos', 0);
    }
}
