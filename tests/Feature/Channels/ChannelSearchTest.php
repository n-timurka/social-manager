<?php

namespace Tests\Feature\Channels;

use App\Models\User;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Http\Client\Request;
use Illuminate\Support\Facades\Http;
use PHPUnit\Framework\Attributes\DataProvider;
use Tests\TestCase;

class ChannelSearchTest extends TestCase
{
    use RefreshDatabase;

    public function test_guests_are_redirected_to_the_login_page(): void
    {
        $response = $this->get(route('youtube.search', ['query' => 'Laravel']));

        $response->assertRedirect(route('login'));
    }

    /**
     * @return array<string, array{array<string, mixed>, string}>
     */
    public static function invalidQueries(): array
    {
        return [
            'missing query' => [
                [],
                'The query field is required.',
            ],
            'query is not a string' => [
                ['query' => ['Laravel']],
                'The query field must be a string.',
            ],
            'query is too long' => [
                ['query' => str_repeat('a', 256)],
                'The query field must not be greater than 255 characters.',
            ],
        ];
    }

    /**
     * @param  array<string, mixed>  $payload
     */
    #[DataProvider('invalidQueries')]
    public function test_search_rejects_an_invalid_query(array $payload, string $message): void
    {
        $user = User::factory()->create();
        Http::preventStrayRequests();

        $response = $this->actingAs($user)->getJson(route('youtube.search', $payload));

        $response->assertUnprocessable();
        $response->assertJsonValidationErrors(['query' => $message]);
        Http::assertNothingSent();
    }

    public function test_search_returns_channel_previews_from_youtube(): void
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
                ],
            ]),
        ]);
        $user = User::factory()->create();

        $response = $this->actingAs($user)->getJson(route('youtube.search', ['query' => 'Laravel']));

        $response->assertOk();
        $response->assertExactJson([
            'channels' => [
                [
                    'youtube_id' => 'UC1234567890abcdefghijkl',
                    'title' => 'Laravel',
                    'description' => 'The Laravel framework channel.',
                    'thumbnail_url' => 'https://i.ytimg.com/high.jpg',
                    'custom_url' => null,
                    'banner_url' => null,
                    'url' => 'https://www.youtube.com/channel/UC1234567890abcdefghijkl',
                    'published_at' => null,
                    'video_count' => null,
                    'view_count' => null,
                    'subscribers_count' => null,
                    'comment_count' => null,
                ],
            ],
        ]);

        Http::assertSent(fn (Request $request): bool => str_starts_with($request->url(), 'https://www.googleapis.com/youtube/v3/search?')
            && $request['q'] === 'Laravel'
            && $request['type'] === 'channel'
            && $request['key'] === 'test-key');
    }

    public function test_search_returns_502_when_youtube_request_fails(): void
    {
        config()->set('services.youtube.key', 'test-key');
        Http::preventStrayRequests();
        Http::fake([
            'https://www.googleapis.com/youtube/v3/search*' => Http::response(['error' => ['message' => 'Quota exceeded']], 403),
        ]);
        $user = User::factory()->create();

        $response = $this->actingAs($user)->getJson(route('youtube.search', ['query' => 'Laravel']));

        $response->assertStatus(502);
        $response->assertExactJson([
            'message' => 'Unable to reach YouTube. Please try again later.',
        ]);
    }
}
