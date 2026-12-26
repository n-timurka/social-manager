<?php

namespace Tests\Feature\Feeds;

use App\Models\Feed;
use App\Models\FeedItem;
use App\Models\User;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Support\Facades\Http;
use PHPUnit\Framework\Attributes\DataProvider;
use Tests\TestCase;

class FeedRefreshTest extends TestCase
{
    use RefreshDatabase;

    /**
     * @return array<string, array{string}>
     */
    public static function refreshRoutes(): array
    {
        return [
            'refresh data' => ['feeds.refresh-data'],
            'refresh items' => ['feeds.refresh-items'],
        ];
    }

    #[DataProvider('refreshRoutes')]
    public function test_guests_are_redirected_to_the_login_page(string $routeName): void
    {
        $feed = Feed::factory()->create();

        $response = $this->post(route($routeName, $feed));

        $response->assertRedirect(route('login'));
    }

    #[DataProvider('refreshRoutes')]
    public function test_users_cannot_refresh_a_feed_they_have_not_added(string $routeName): void
    {
        Http::preventStrayRequests();
        $user = User::factory()->create();
        $otherUser = User::factory()->create();
        $feed = Feed::factory()->create();
        $otherUser->feeds()->attach($feed);

        $response = $this->actingAs($user)
            ->from(route('feeds.index'))
            ->post(route($routeName, $feed));

        $response->assertNotFound();
        Http::assertNothingSent();
    }

    public function test_refresh_data_updates_only_the_feed_details(): void
    {
        $this->freezeTime();
        Http::preventStrayRequests();
        Http::fake([
            'https://blog.laravel.com/feed' => Http::response($this->rssFeed(), 200, [
                'Content-Type' => 'application/rss+xml',
            ]),
        ]);
        $user = User::factory()->create();
        $feed = Feed::factory()->create([
            'url' => 'https://blog.laravel.com/feed',
            'title' => 'Old title',
            'description' => 'Old description.',
            'type' => 'atom',
            'synced_at' => now()->subDays(5),
        ]);
        $user->feeds()->attach($feed);
        $existingItem = FeedItem::factory()->for($feed)->create([
            'guid' => 'existing-item',
            'title' => 'Existing item',
            'synced_at' => now()->subDays(5),
        ]);
        $originalItemSyncedAt = $existingItem->synced_at?->toIso8601String();

        $response = $this->actingAs($user)
            ->from(route('feeds.show', $feed))
            ->post(route('feeds.refresh-data', $feed));

        $response->assertRedirect(route('feeds.show', $feed));
        $response->assertInertiaFlash('toast', [
            'type' => 'success',
            'message' => 'Feed data refreshed.',
        ]);

        $feed->refresh();
        $this->assertSame('Laravel Blog', $feed->title);
        $this->assertSame('News & updates from the Laravel team.', $feed->description);
        $this->assertSame('https://blog.laravel.com', $feed->website_url);
        $this->assertSame('rss', $feed->type);
        $this->assertSame('https://blog.laravel.com/logo.png', $feed->image_url);
        $this->assertSame(now()->toIso8601String(), $feed->synced_at?->toIso8601String());
        $this->assertDatabaseCount('feeds', 1);
        $this->assertDatabaseCount('feed_items', 1);
        $this->assertSame($originalItemSyncedAt, $existingItem->fresh()->synced_at?->toIso8601String());
    }

    public function test_refresh_data_returns_an_error_when_the_feed_is_not_found(): void
    {
        Http::preventStrayRequests();
        Http::fake([
            'https://blog.laravel.com/feed' => Http::response('Not Found', 404),
        ]);
        $user = User::factory()->create();
        $feed = Feed::factory()->create([
            'url' => 'https://blog.laravel.com/feed',
            'title' => 'Old title',
        ]);
        $user->feeds()->attach($feed);

        $response = $this->actingAs($user)
            ->from(route('feeds.show', $feed))
            ->post(route('feeds.refresh-data', $feed));

        $response->assertRedirect(route('feeds.show', $feed));
        $response->assertInertiaFlash('toast', [
            'type' => 'error',
            'message' => 'That feed could not be found.',
        ]);
        $this->assertSame('Old title', $feed->fresh()->title);
    }

    public function test_refresh_data_returns_an_error_when_the_request_fails(): void
    {
        Http::preventStrayRequests();
        Http::fake([
            'https://blog.laravel.com/feed' => Http::response('Server Error', 500),
        ]);
        $user = User::factory()->create();
        $feed = Feed::factory()->create(['url' => 'https://blog.laravel.com/feed']);
        $user->feeds()->attach($feed);

        $response = $this->actingAs($user)
            ->from(route('feeds.show', $feed))
            ->post(route('feeds.refresh-data', $feed));

        $response->assertRedirect(route('feeds.show', $feed));
        $response->assertInertiaFlash('toast', [
            'type' => 'error',
            'message' => 'Unable to reach that feed. Please try again later.',
        ]);
    }

    public function test_refresh_items_upserts_the_items_from_the_feed(): void
    {
        $this->freezeTime();
        Http::preventStrayRequests();
        Http::fake([
            'https://blog.laravel.com/feed' => Http::response($this->rssFeed(), 200, [
                'Content-Type' => 'application/rss+xml',
            ]),
        ]);
        $user = User::factory()->create();
        $feed = Feed::factory()->create([
            'url' => 'https://blog.laravel.com/feed',
            'title' => 'Original title',
        ]);
        $user->feeds()->attach($feed);
        $existingItem = FeedItem::factory()->for($feed)->create([
            'guid' => 'https://blog.laravel.com/first',
            'title' => 'Old first title',
            'summary' => 'Old summary.',
            'synced_at' => now()->subDays(5),
        ]);
        $otherFeed = Feed::factory()->create();
        $otherItem = FeedItem::factory()->for($otherFeed)->create([
            'guid' => 'other-item',
            'title' => 'Other item',
            'synced_at' => now()->subDays(5),
        ]);

        $response = $this->actingAs($user)
            ->from(route('feeds.show', $feed))
            ->post(route('feeds.refresh-items', $feed));

        $response->assertRedirect(route('feeds.show', $feed));
        $response->assertInertiaFlash('toast', [
            'type' => 'success',
            'message' => 'Feed items refreshed.',
        ]);

        $this->assertDatabaseCount('feed_items', 3);
        $existingItem->refresh();
        $this->assertSame($feed->id, $existingItem->feed_id);
        $this->assertSame('First post', $existingItem->title);
        $this->assertSame('https://blog.laravel.com/first', $existingItem->url);
        $this->assertSame('Hello world & friends.', $existingItem->summary);
        $this->assertSame('Taylor', $existingItem->author);
        $this->assertSame('2026-01-15T10:00:00+00:00', $existingItem->published_at?->toIso8601String());
        $this->assertSame(now()->toIso8601String(), $existingItem->synced_at?->toIso8601String());

        $newItem = FeedItem::query()->where('guid', 'https://blog.laravel.com/second')->first();
        $this->assertNotNull($newItem);
        $this->assertSame($feed->id, $newItem->feed_id);
        $this->assertSame('Second post', $newItem->title);
        $this->assertSame('Second summary.', $newItem->summary);
        $this->assertSame(now()->toIso8601String(), $newItem->synced_at?->toIso8601String());

        $this->assertSame('Original title', $feed->fresh()->title);
        $this->assertSame('other-item', $otherItem->fresh()->guid);
        $this->assertSame($otherFeed->id, $otherItem->fresh()->feed_id);
    }

    public function test_refresh_items_returns_an_error_when_the_request_fails(): void
    {
        Http::preventStrayRequests();
        Http::fake([
            'https://blog.laravel.com/feed' => Http::response('Server Error', 500),
        ]);
        $user = User::factory()->create();
        $feed = Feed::factory()->create(['url' => 'https://blog.laravel.com/feed']);
        $user->feeds()->attach($feed);

        $response = $this->actingAs($user)
            ->from(route('feeds.show', $feed))
            ->post(route('feeds.refresh-items', $feed));

        $response->assertRedirect(route('feeds.show', $feed));
        $response->assertInertiaFlash('toast', [
            'type' => 'error',
            'message' => 'Unable to reach that feed. Please try again later.',
        ]);
        $this->assertDatabaseCount('feed_items', 0);
    }

    private function rssFeed(): string
    {
        return <<<'XML'
<?xml version="1.0" encoding="UTF-8"?>
<rss version="2.0" xmlns:dc="http://purl.org/dc/elements/1.1/">
    <channel>
        <title>Laravel Blog</title>
        <link>https://blog.laravel.com</link>
        <description>News &amp; updates from the Laravel team.</description>
        <image>
            <url>https://blog.laravel.com/logo.png</url>
        </image>
        <item>
            <title>First post</title>
            <link>https://blog.laravel.com/first</link>
            <guid>https://blog.laravel.com/first</guid>
            <description><![CDATA[<p>Hello <strong>world</strong> &amp; friends.</p>]]></description>
            <pubDate>Thu, 15 Jan 2026 10:00:00 GMT</pubDate>
            <dc:creator>Taylor</dc:creator>
            <enclosure url="https://blog.laravel.com/first.png" type="image/png" />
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
