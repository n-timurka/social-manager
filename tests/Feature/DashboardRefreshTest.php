<?php

namespace Tests\Feature;

use App\Models\Channel;
use App\Models\Feed;
use App\Models\FeedItem;
use App\Models\Release;
use App\Models\Repository;
use App\Models\User;
use App\Models\Video;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Support\Facades\Http;
use Tests\TestCase;

class DashboardRefreshTest extends TestCase
{
    use RefreshDatabase;

    public function test_guests_are_redirected_to_the_login_page(): void
    {
        $response = $this->post(route('dashboard.refresh'));

        $response->assertRedirect(route('login'));
    }

    public function test_users_can_refresh_content_for_all_of_their_sources(): void
    {
        $this->freezeTime();
        $this->configureExternalServices();
        Http::preventStrayRequests();
        Http::fake([
            'https://www.googleapis.com/youtube/v3/search*' => Http::response([
                'items' => [
                    ['id' => ['videoId' => 'video000001']],
                ],
            ]),
            'https://www.googleapis.com/youtube/v3/videos*' => Http::response([
                'items' => [
                    $this->videoResponse('video000001', 'Laravel 13 is here'),
                ],
            ]),
            'https://api.github.com/repos/laravel/framework/releases*' => Http::response([
                $this->releaseResponse(1001, 'v12.0.0', 'Laravel 12'),
            ]),
            'https://blog.laravel.com/feed' => Http::response($this->rssFeed(), 200, [
                'Content-Type' => 'application/rss+xml',
            ]),
        ]);

        $user = User::factory()->create();

        $channel = Channel::factory()->create(['youtube_id' => 'UC1234567890abcdefghijkl']);
        $existingVideo = Video::factory()->for($channel)->create([
            'youtube_id' => 'video000001',
            'title' => 'Old title',
            'synced_at' => now()->subDays(5),
        ]);
        $user->channels()->attach($channel);

        $repository = Repository::factory()->create(['name' => 'laravel/framework']);
        $existingRelease = Release::factory()->for($repository)->create([
            'github_id' => 1001,
            'tag_name' => 'v11.0.0',
            'name' => 'Old release',
            'synced_at' => now()->subDays(5),
        ]);
        $user->repositories()->attach($repository);

        $feed = Feed::factory()->create(['url' => 'https://blog.laravel.com/feed']);
        $existingFeedItem = FeedItem::factory()->for($feed)->create([
            'guid' => 'https://blog.laravel.com/first',
            'title' => 'Old post',
            'synced_at' => now()->subDays(5),
        ]);
        $user->feeds()->attach($feed);

        $otherUser = User::factory()->create();
        $otherChannel = Channel::factory()->create(['youtube_id' => 'UCother1234567890abcdefgh']);
        $otherRepository = Repository::factory()->create(['name' => 'other/repository']);
        $otherFeed = Feed::factory()->create(['url' => 'https://other.test/feed']);
        $otherUser->channels()->attach($otherChannel);
        $otherUser->repositories()->attach($otherRepository);
        $otherUser->feeds()->attach($otherFeed);

        $response = $this->actingAs($user)
            ->from(route('dashboard'))
            ->post(route('dashboard.refresh'));

        $response->assertRedirect(route('dashboard'));
        $response->assertInertiaFlash('toast', [
            'type' => 'success',
            'message' => 'Content refreshed.',
        ]);

        $this->assertDatabaseCount('videos', 1);
        $existingVideo->refresh();
        $this->assertSame('Laravel 13 is here', $existingVideo->title);
        $this->assertSame(now()->toIso8601String(), $existingVideo->synced_at?->toIso8601String());

        $this->assertDatabaseCount('releases', 1);
        $existingRelease->refresh();
        $this->assertSame('Laravel 12', $existingRelease->name);
        $this->assertSame(now()->toIso8601String(), $existingRelease->synced_at?->toIso8601String());

        $this->assertDatabaseCount('feed_items', 2);
        $existingFeedItem->refresh();
        $this->assertSame('First post', $existingFeedItem->title);
        $this->assertSame(now()->toIso8601String(), $existingFeedItem->synced_at?->toIso8601String());

        Http::assertNotSent(fn ($request): bool => str_contains($request->url(), 'UCother1234567890abcdefgh')
            || str_contains($request->url(), 'other/repository')
            || str_contains($request->url(), 'other.test'));
    }

    public function test_refresh_continues_with_other_sources_when_one_source_fails(): void
    {
        $this->freezeTime();
        $this->configureExternalServices();
        Http::preventStrayRequests();
        Http::fake([
            'https://www.googleapis.com/youtube/v3/search*' => Http::response([
                'items' => [
                    ['id' => ['videoId' => 'video000001']],
                ],
            ]),
            'https://www.googleapis.com/youtube/v3/videos*' => Http::response([
                'items' => [
                    $this->videoResponse('video000001', 'Laravel 13 is here'),
                ],
            ]),
            'https://api.github.com/repos/laravel/framework/releases*' => Http::response([
                'message' => 'API rate limit exceeded',
            ], 403),
            'https://blog.laravel.com/feed' => Http::response($this->rssFeed(), 200, [
                'Content-Type' => 'application/rss+xml',
            ]),
        ]);

        $user = User::factory()->create();
        $channel = Channel::factory()->create(['youtube_id' => 'UC1234567890abcdefghijkl']);
        $repository = Repository::factory()->create(['name' => 'laravel/framework']);
        $feed = Feed::factory()->create(['url' => 'https://blog.laravel.com/feed']);
        $user->channels()->attach($channel);
        $user->repositories()->attach($repository);
        $user->feeds()->attach($feed);

        $response = $this->actingAs($user)
            ->from(route('dashboard'))
            ->post(route('dashboard.refresh'));

        $response->assertRedirect(route('dashboard'));
        $response->assertInertiaFlash('toast', [
            'type' => 'error',
            'message' => 'Some content could not be refreshed. Please try again later.',
        ]);

        $this->assertDatabaseHas('videos', [
            'channel_id' => $channel->id,
            'youtube_id' => 'video000001',
            'title' => 'Laravel 13 is here',
        ]);
        $this->assertDatabaseCount('releases', 0);
        $this->assertDatabaseCount('feed_items', 2);
    }

    public function test_refresh_succeeds_without_sources_or_requests(): void
    {
        Http::preventStrayRequests();
        $user = User::factory()->create();

        $response = $this->actingAs($user)
            ->from(route('dashboard'))
            ->post(route('dashboard.refresh'));

        $response->assertRedirect(route('dashboard'));
        $response->assertInertiaFlash('toast', [
            'type' => 'success',
            'message' => 'Content refreshed.',
        ]);
        Http::assertNothingSent();
    }

    private function configureExternalServices(): void
    {
        config()->set('services.youtube.key', 'test-key');
        config()->set('services.github.token', null);
    }

    /**
     * @return array<string, mixed>
     */
    private function videoResponse(string $videoId, string $title): array
    {
        return [
            'id' => $videoId,
            'snippet' => [
                'title' => $title,
                'description' => 'What is new in Laravel 13.',
                'tags' => ['Laravel', 'PHP'],
                'thumbnails' => [
                    'high' => ['url' => 'https://i.ytimg.com/vi/'.$videoId.'/hqdefault.jpg'],
                ],
                'publishedAt' => '2026-01-15T10:00:00Z',
            ],
            'contentDetails' => ['duration' => 'PT12M34S'],
            'statistics' => [
                'viewCount' => '150000',
                'likeCount' => '12000',
                'commentCount' => '340',
            ],
            'status' => ['embeddable' => true],
        ];
    }

    /**
     * @return array<string, mixed>
     */
    private function releaseResponse(int $id, string $tag, string $name): array
    {
        return [
            'id' => $id,
            'tag_name' => $tag,
            'name' => $name,
            'html_url' => 'https://github.com/laravel/framework/releases/tag/'.$tag,
            'body' => 'Release notes.',
            'author' => [
                'login' => 'taylorotwell',
                'avatar_url' => 'https://avatars.githubusercontent.com/u/463230?v=4',
            ],
            'prerelease' => false,
            'draft' => false,
            'assets' => [],
            'published_at' => '2026-01-15T10:00:00Z',
        ];
    }

    private function rssFeed(): string
    {
        return <<<'XML'
<?xml version="1.0" encoding="UTF-8"?>
<rss version="2.0">
    <channel>
        <title>Laravel Blog</title>
        <link>https://blog.laravel.com</link>
        <item>
            <title>First post</title>
            <link>https://blog.laravel.com/first</link>
            <guid>https://blog.laravel.com/first</guid>
            <description>Hello world.</description>
            <pubDate>Thu, 15 Jan 2026 10:00:00 GMT</pubDate>
        </item>
        <item>
            <title>Second post</title>
            <link>https://blog.laravel.com/second</link>
            <description>Second summary.</description>
            <pubDate>Fri, 16 Jan 2026 10:00:00 GMT</pubDate>
        </item>
    </channel>
</rss>
XML;
    }
}
