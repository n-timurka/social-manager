<?php

namespace Tests\Feature\Channels;

use App\Models\Channel;
use App\Models\User;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Http\Client\Request;
use Illuminate\Support\Facades\Http;
use PHPUnit\Framework\Attributes\DataProvider;
use Tests\TestCase;

class ChannelStoreTest extends TestCase
{
    use RefreshDatabase;

    public function test_guests_are_redirected_to_the_login_page(): void
    {
        $response = $this->post(route('youtube.channels.store'), [
            'youtube_id' => 'UC1234567890abcdefghijkl',
        ]);

        $response->assertRedirect(route('login'));
    }

    /**
     * @return array<string, array{array<string, mixed>, string}>
     */
    public static function invalidPayloads(): array
    {
        return [
            'missing youtube id' => [
                [],
                'The youtube id field is required.',
            ],
            'youtube id is not a string' => [
                ['youtube_id' => ['UC1234567890abcdefghijkl']],
                'The youtube id field must be a string.',
            ],
            'youtube id is too long' => [
                ['youtube_id' => str_repeat('a', 256)],
                'The youtube id field must not be greater than 255 characters.',
            ],
        ];
    }

    /**
     * @param  array<string, mixed>  $payload
     */
    #[DataProvider('invalidPayloads')]
    public function test_store_rejects_an_invalid_payload(array $payload, string $message): void
    {
        $user = User::factory()->create();
        Http::preventStrayRequests();

        $response = $this->actingAs($user)
            ->from(route('youtube.index'))
            ->post(route('youtube.channels.store'), $payload);

        $response->assertRedirect(route('youtube.index'));
        $response->assertSessionHasErrors(['youtube_id' => $message]);
        $this->assertDatabaseCount('channels', 0);
        $this->assertDatabaseCount('channel_user', 0);
        Http::assertNothingSent();
    }

    public function test_store_creates_a_channel_from_youtube_and_connects_it_to_the_user(): void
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
                            'title' => 'Laravel',
                            'description' => 'The Laravel framework channel.',
                            'customUrl' => '@laravelphp',
                            'publishedAt' => '2008-03-06T10:00:00Z',
                            'thumbnails' => [
                                'high' => ['url' => 'https://i.ytimg.com/high.jpg'],
                            ],
                        ],
                        'brandingSettings' => [
                            'image' => [
                                'bannerExternalUrl' => 'https://yt3.googleusercontent.com/banner.jpg',
                            ],
                        ],
                        'statistics' => [
                            'videoCount' => '2000',
                            'viewCount' => '123456789',
                            'subscriberCount' => '250000',
                            'commentCount' => '4567',
                        ],
                    ],
                ],
            ]),
        ]);
        $user = User::factory()->create();

        $response = $this->actingAs($user)
            ->from(route('youtube.index'))
            ->post(route('youtube.channels.store'), [
                'youtube_id' => 'UC1234567890abcdefghijkl',
            ]);

        $response->assertRedirect(route('youtube.index'));
        $response->assertSessionHasNoErrors();

        $channel = Channel::query()->where('youtube_id', 'UC1234567890abcdefghijkl')->first();

        $this->assertNotNull($channel);
        $this->assertSame('Laravel', $channel->title);
        $this->assertSame('The Laravel framework channel.', $channel->description);
        $this->assertSame('https://i.ytimg.com/high.jpg', $channel->thumbnail_url);
        $this->assertSame('https://www.youtube.com/channel/UC1234567890abcdefghijkl', $channel->url);
        $this->assertSame('@laravelphp', $channel->custom_url);
        $this->assertSame('https://yt3.googleusercontent.com/banner.jpg', $channel->banner_url);
        $this->assertSame('2008-03-06T10:00:00+00:00', $channel->published_at?->toIso8601String());
        $this->assertSame(2000, $channel->video_count);
        $this->assertSame(123456789, $channel->view_count);
        $this->assertSame(250000, $channel->subscribers_count);
        $this->assertSame(4567, $channel->comment_count);
        $this->assertSame(now()->toIso8601String(), $channel->synced_at?->toIso8601String());
        $this->assertDatabaseCount('channels', 1);
        $this->assertDatabaseHas('channel_user', [
            'channel_id' => $channel->id,
            'user_id' => $user->id,
        ]);

        Http::assertSent(fn (Request $request): bool => str_starts_with($request->url(), 'https://www.googleapis.com/youtube/v3/channels?')
            && $request->data() === [
                'part' => 'snippet,brandingSettings,statistics',
                'id' => 'UC1234567890abcdefghijkl',
                'key' => 'test-key',
            ]);
    }

    public function test_store_reuses_an_existing_channel_without_calling_youtube(): void
    {
        config()->set('services.youtube.key', '');
        Http::preventStrayRequests();
        $user = User::factory()->create();
        $otherUser = User::factory()->create();
        $existingChannel = Channel::factory()->create([
            'youtube_id' => 'UC1234567890abcdefghijkl',
            'title' => 'Laravel',
        ]);
        $otherUser->channels()->attach($existingChannel);

        $response = $this->actingAs($user)
            ->from(route('youtube.index'))
            ->post(route('youtube.channels.store'), [
                'youtube_id' => 'UC1234567890abcdefghijkl',
            ]);

        $response->assertRedirect(route('youtube.index'));
        $response->assertSessionHasNoErrors();
        $this->assertDatabaseCount('channels', 1);
        $this->assertDatabaseCount('channel_user', 2);
        $this->assertDatabaseHas('channel_user', [
            'channel_id' => $existingChannel->id,
            'user_id' => $user->id,
        ]);
        $this->assertDatabaseHas('channel_user', [
            'channel_id' => $existingChannel->id,
            'user_id' => $otherUser->id,
        ]);
        Http::assertNothingSent();
    }

    public function test_store_does_not_duplicate_an_existing_connection(): void
    {
        Http::preventStrayRequests();
        $user = User::factory()->create();
        $channel = Channel::factory()->create();
        $user->channels()->attach($channel);

        $response = $this->actingAs($user)
            ->from(route('youtube.index'))
            ->post(route('youtube.channels.store'), [
                'youtube_id' => $channel->youtube_id,
            ]);

        $response->assertRedirect(route('youtube.index'));
        $response->assertSessionHasNoErrors();
        $this->assertDatabaseCount('channels', 1);
        $this->assertDatabaseCount('channel_user', 1);
    }

    public function test_store_returns_an_error_when_youtube_channel_is_not_found(): void
    {
        config()->set('services.youtube.key', 'test-key');
        Http::preventStrayRequests();
        Http::fake([
            'https://www.googleapis.com/youtube/v3/channels*' => Http::response(['items' => []]),
        ]);
        $user = User::factory()->create();

        $response = $this->actingAs($user)
            ->from(route('youtube.index'))
            ->post(route('youtube.channels.store'), [
                'youtube_id' => 'UCmissing',
            ]);

        $response->assertRedirect(route('youtube.index'));
        $response->assertSessionHasErrors([
            'youtube_id' => 'That YouTube channel could not be found.',
        ]);
        $this->assertDatabaseCount('channels', 0);
        $this->assertDatabaseCount('channel_user', 0);
    }

    public function test_store_returns_an_error_when_youtube_request_fails(): void
    {
        config()->set('services.youtube.key', 'test-key');
        Http::preventStrayRequests();
        Http::fake([
            'https://www.googleapis.com/youtube/v3/channels*' => Http::response(['error' => ['message' => 'Quota exceeded']], 403),
        ]);
        $user = User::factory()->create();

        $response = $this->actingAs($user)
            ->from(route('youtube.index'))
            ->post(route('youtube.channels.store'), [
                'youtube_id' => 'UC1234567890abcdefghijkl',
            ]);

        $response->assertRedirect(route('youtube.index'));
        $response->assertSessionHasErrors([
            'youtube_id' => 'Unable to reach YouTube. Please try again later.',
        ]);
        $this->assertDatabaseCount('channels', 0);
        $this->assertDatabaseCount('channel_user', 0);
    }
}
