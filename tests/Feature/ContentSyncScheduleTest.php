<?php

namespace Tests\Feature;

use App\Models\Channel;
use App\Models\Feed;
use App\Models\Repository;
use App\Models\User;
use Illuminate\Console\Scheduling\Schedule;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Support\Facades\Http;
use Tests\TestCase;

class ContentSyncScheduleTest extends TestCase
{
    use RefreshDatabase;

    public function test_content_sync_is_scheduled_to_run_every_night(): void
    {
        $event = $this->scheduledEvent();

        $this->assertSame('0 2 * * *', $event->expression);
    }

    public function test_scheduled_sync_updates_only_sources_tracked_by_users(): void
    {
        $this->freezeTime();
        config()->set('services.youtube.key', 'test-key');
        config()->set('services.github.token', null);
        Http::preventStrayRequests();
        Http::fake([
            'https://www.googleapis.com/youtube/v3/search*' => Http::response([
                'items' => [
                    ['id' => ['videoId' => 'video000001']],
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
                                'high' => ['url' => 'https://i.ytimg.com/vi/video000001/hqdefault.jpg'],
                            ],
                            'publishedAt' => '2026-01-15T10:00:00Z',
                        ],
                        'contentDetails' => ['duration' => 'PT12M34S'],
                        'statistics' => [],
                        'status' => ['embeddable' => true],
                    ],
                ],
            ]),
            'https://api.github.com/repos/laravel/framework/releases*' => Http::response([
                [
                    'id' => 1001,
                    'tag_name' => 'v12.0.0',
                    'name' => 'Laravel 12',
                    'html_url' => 'https://github.com/laravel/framework/releases/tag/v12.0.0',
                    'body' => 'Release notes.',
                    'author' => [
                        'login' => 'taylorotwell',
                        'avatar_url' => 'https://avatars.githubusercontent.com/u/463230?v=4',
                    ],
                    'prerelease' => false,
                    'draft' => false,
                    'assets' => [],
                    'published_at' => '2026-01-15T10:00:00Z',
                ],
            ]),
            'https://blog.laravel.com/feed' => Http::response($this->rssFeed(), 200, [
                'Content-Type' => 'application/rss+xml',
            ]),
        ]);

        $user = User::factory()->create();
        $otherUser = User::factory()->create();

        $channel = Channel::factory()->create(['youtube_id' => 'UC1234567890abcdefghijkl']);
        $repository = Repository::factory()->create(['name' => 'laravel/framework']);
        $feed = Feed::factory()->create(['url' => 'https://blog.laravel.com/feed']);
        $user->channels()->attach($channel);
        $user->repositories()->attach($repository);
        $user->feeds()->attach($feed);
        $otherUser->channels()->attach($channel);
        $otherUser->feeds()->attach($feed);

        Channel::factory()->create(['youtube_id' => 'UCuntracked1234567890abcd']);
        Repository::factory()->create(['name' => 'untracked/repository']);
        Feed::factory()->create(['url' => 'https://untracked.test/feed']);

        $this->scheduledEvent()->run($this->app);

        $this->assertDatabaseHas('videos', [
            'channel_id' => $channel->id,
            'youtube_id' => 'video000001',
            'title' => 'Laravel 13 is here',
            'synced_at' => now()->toDateTimeString(),
        ]);
        $this->assertDatabaseHas('releases', [
            'repository_id' => $repository->id,
            'github_id' => 1001,
            'tag_name' => 'v12.0.0',
            'synced_at' => now()->toDateTimeString(),
        ]);
        $this->assertDatabaseHas('feed_items', [
            'feed_id' => $feed->id,
            'guid' => 'https://blog.laravel.com/first',
            'title' => 'First post',
            'synced_at' => now()->toDateTimeString(),
        ]);
        $this->assertDatabaseCount('videos', 1);
        $this->assertDatabaseCount('releases', 1);
        $this->assertDatabaseCount('feed_items', 2);

        Http::assertNotSent(fn ($request): bool => str_contains($request->url(), 'UCuntracked1234567890abcd')
            || str_contains($request->url(), 'untracked/repository')
            || str_contains($request->url(), 'untracked.test'));
        Http::assertSentCount(4);
    }

    public function test_scheduled_sync_continues_when_a_source_fails(): void
    {
        config()->set('services.youtube.key', 'test-key');
        config()->set('services.github.token', null);
        Http::preventStrayRequests();
        Http::fake([
            'https://www.googleapis.com/youtube/v3/search*' => Http::response([
                'items' => [
                    ['id' => ['videoId' => 'video000001']],
                ],
            ]),
            'https://www.googleapis.com/youtube/v3/videos*' => Http::response([
                'items' => [
                    [
                        'id' => 'video000001',
                        'snippet' => ['title' => 'Laravel 13 is here'],
                        'contentDetails' => [],
                        'statistics' => [],
                        'status' => ['embeddable' => true],
                    ],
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

        $this->scheduledEvent()->run($this->app);

        $this->assertDatabaseCount('videos', 1);
        $this->assertDatabaseCount('releases', 0);
        $this->assertDatabaseCount('feed_items', 2);
    }

    private function scheduledEvent(): object
    {
        $event = collect(app(Schedule::class)->events())
            ->first(fn (object $event): bool => ($event->description ?? null) === 'sync-content');

        $this->assertNotNull($event, 'The sync-content scheduled event is not registered.');

        return $event;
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
