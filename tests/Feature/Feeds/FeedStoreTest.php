<?php

namespace Tests\Feature\Feeds;

use App\Models\Feed;
use App\Models\FeedItem;
use App\Models\User;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Http\Client\Request;
use Illuminate\Support\Facades\Http;
use PHPUnit\Framework\Attributes\DataProvider;
use Tests\TestCase;

class FeedStoreTest extends TestCase
{
    use RefreshDatabase;

    public function test_guests_are_redirected_to_the_login_page(): void
    {
        $response = $this->post(route('feeds.store'), [
            'url' => 'https://blog.laravel.com/feed',
        ]);

        $response->assertRedirect(route('login'));
    }

    /**
     * @return array<string, array{array<string, mixed>, string}>
     */
    public static function invalidPayloads(): array
    {
        return [
            'missing url' => [
                [],
                'The url field is required.',
            ],
            'url is not a string' => [
                ['url' => ['https://blog.laravel.com/feed']],
                'The url field must be a string.',
            ],
            'url is too long' => [
                ['url' => 'https://example.com/'.str_repeat('a', 2048)],
                'The url field must not be greater than 2048 characters.',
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
            ->from(route('feeds.index'))
            ->post(route('feeds.store'), $payload);

        $response->assertRedirect(route('feeds.index'));
        $response->assertSessionHasErrors(['url' => $message]);
        $this->assertDatabaseCount('feeds', 0);
        $this->assertDatabaseCount('feed_items', 0);
        $this->assertDatabaseCount('feed_user', 0);
        Http::assertNothingSent();
    }

    public function test_store_creates_a_feed_from_a_url_and_loads_its_latest_content(): void
    {
        $this->freezeTime();
        Http::preventStrayRequests();
        Http::fake([
            'https://blog.laravel.com/feed' => Http::response($this->rssFeed(), 200, [
                'Content-Type' => 'application/rss+xml; charset=UTF-8',
            ]),
        ]);
        $user = User::factory()->create();

        $response = $this->actingAs($user)
            ->from(route('feeds.index'))
            ->post(route('feeds.store'), [
                'url' => 'https://blog.laravel.com/feed',
            ]);

        $response->assertRedirect(route('feeds.index'));
        $response->assertSessionHasNoErrors();
        $response->assertInertiaFlash('toast', [
            'type' => 'success',
            'message' => 'Feed added.',
        ]);

        $feed = Feed::query()->where('url', 'https://blog.laravel.com/feed')->first();

        $this->assertNotNull($feed);
        $this->assertSame('https://blog.laravel.com', $feed->website_url);
        $this->assertSame('Laravel Blog', $feed->title);
        $this->assertSame('News & updates from the Laravel team.', $feed->description);
        $this->assertSame('rss', $feed->type);
        $this->assertSame('https://blog.laravel.com/logo.png', $feed->image_url);
        $this->assertSame(now()->toIso8601String(), $feed->synced_at?->toIso8601String());
        $this->assertDatabaseCount('feeds', 1);
        $this->assertDatabaseCount('feed_items', 2);
        $this->assertDatabaseHas('feed_user', [
            'feed_id' => $feed->id,
            'user_id' => $user->id,
        ]);

        $item = FeedItem::query()->where('guid', 'https://blog.laravel.com/first')->first();

        $this->assertNotNull($item);
        $this->assertSame($feed->id, $item->feed_id);
        $this->assertSame('First post', $item->title);
        $this->assertSame('https://blog.laravel.com/first', $item->url);
        $this->assertSame('Hello world & friends.', $item->summary);
        $this->assertSame('Taylor', $item->author);
        $this->assertSame('https://blog.laravel.com/first.png', $item->image_url);
        $this->assertSame('2026-01-15T10:00:00+00:00', $item->published_at?->toIso8601String());
        $this->assertSame(now()->toIso8601String(), $item->synced_at?->toIso8601String());

        Http::assertSentCount(1);
        Http::assertSent(fn (Request $request): bool => $request->url() === 'https://blog.laravel.com/feed');
    }

    public function test_store_discovers_a_feed_from_a_website_url_and_loads_its_content(): void
    {
        $this->freezeTime();
        Http::preventStrayRequests();
        Http::fake([
            'https://example.com' => Http::response(
                '<!doctype html><html><head><link rel="alternate" type="application/atom+xml" href="/atom.xml"></head><body></body></html>',
                200,
                ['Content-Type' => 'text/html'],
            ),
            'https://example.com/atom.xml' => Http::response($this->atomFeed(), 200, [
                'Content-Type' => 'application/atom+xml',
            ]),
        ]);
        $user = User::factory()->create();

        $response = $this->actingAs($user)
            ->from(route('feeds.index'))
            ->post(route('feeds.store'), [
                'url' => 'example.com',
            ]);

        $response->assertRedirect(route('feeds.index'));
        $response->assertSessionHasNoErrors();

        $feed = Feed::query()->where('url', 'https://example.com/atom.xml')->first();

        $this->assertNotNull($feed);
        $this->assertSame('atom', $feed->type);
        $this->assertSame('Example Atom', $feed->title);
        $this->assertSame('https://example.com/', $feed->website_url);
        $this->assertDatabaseCount('feed_items', 1);
        $this->assertDatabaseHas('feed_items', [
            'feed_id' => $feed->id,
            'guid' => 'urn:uuid:1234',
            'title' => 'Atom entry',
        ]);
        $this->assertDatabaseHas('feed_user', [
            'feed_id' => $feed->id,
            'user_id' => $user->id,
        ]);
        Http::assertSentCount(2);
    }

    public function test_store_reuses_an_existing_feed_without_calling_the_remote_url(): void
    {
        Http::preventStrayRequests();
        $user = User::factory()->create();
        $otherUser = User::factory()->create();
        $existingFeed = Feed::factory()->create([
            'url' => 'https://blog.laravel.com/feed',
            'title' => 'Laravel Blog',
        ]);
        $otherUser->feeds()->attach($existingFeed);

        $response = $this->actingAs($user)
            ->from(route('feeds.index'))
            ->post(route('feeds.store'), [
                'url' => 'https://blog.laravel.com/feed',
            ]);

        $response->assertRedirect(route('feeds.index'));
        $response->assertSessionHasNoErrors();
        $this->assertDatabaseCount('feeds', 1);
        $this->assertDatabaseCount('feed_user', 2);
        $this->assertDatabaseHas('feed_user', [
            'feed_id' => $existingFeed->id,
            'user_id' => $user->id,
        ]);
        $this->assertDatabaseHas('feed_user', [
            'feed_id' => $existingFeed->id,
            'user_id' => $otherUser->id,
        ]);
        Http::assertNothingSent();
    }

    public function test_store_does_not_duplicate_an_existing_connection(): void
    {
        Http::preventStrayRequests();
        $user = User::factory()->create();
        $feed = Feed::factory()->create(['url' => 'https://blog.laravel.com/feed']);
        $user->feeds()->attach($feed);

        $response = $this->actingAs($user)
            ->from(route('feeds.index'))
            ->post(route('feeds.store'), [
                'url' => $feed->url,
            ]);

        $response->assertRedirect(route('feeds.index'));
        $response->assertSessionHasNoErrors();
        $this->assertDatabaseCount('feeds', 1);
        $this->assertDatabaseCount('feed_user', 1);
        Http::assertNothingSent();
    }

    public function test_store_returns_an_error_when_the_url_is_not_a_valid_feed(): void
    {
        Http::preventStrayRequests();
        Http::fake([
            'https://example.com/page' => Http::response('<html><body>No feed</body></html>', 200, [
                'Content-Type' => 'text/html',
            ]),
        ]);
        $user = User::factory()->create();

        $response = $this->actingAs($user)
            ->from(route('feeds.index'))
            ->post(route('feeds.store'), [
                'url' => 'https://example.com/page',
            ]);

        $response->assertRedirect(route('feeds.index'));
        $response->assertSessionHasErrors([
            'url' => 'That URL does not look like a valid RSS or Atom feed.',
        ]);
        $this->assertDatabaseCount('feeds', 0);
        $this->assertDatabaseCount('feed_items', 0);
        $this->assertDatabaseCount('feed_user', 0);
    }

    public function test_store_returns_an_error_for_an_invalid_url_without_sending_a_request(): void
    {
        Http::preventStrayRequests();
        $user = User::factory()->create();

        $response = $this->actingAs($user)
            ->from(route('feeds.index'))
            ->post(route('feeds.store'), [
                'url' => 'not a url',
            ]);

        $response->assertRedirect(route('feeds.index'));
        $response->assertSessionHasErrors([
            'url' => 'That URL does not look like a valid RSS or Atom feed.',
        ]);
        Http::assertNothingSent();
    }

    public function test_store_returns_an_error_when_the_feed_does_not_exist(): void
    {
        Http::preventStrayRequests();
        Http::fake([
            'https://example.com/missing' => Http::response('Not Found', 404),
        ]);
        $user = User::factory()->create();

        $response = $this->actingAs($user)
            ->from(route('feeds.index'))
            ->post(route('feeds.store'), [
                'url' => 'https://example.com/missing',
            ]);

        $response->assertRedirect(route('feeds.index'));
        $response->assertSessionHasErrors([
            'url' => 'That URL does not look like a valid RSS or Atom feed.',
        ]);
        $this->assertDatabaseCount('feeds', 0);
    }

    public function test_store_returns_an_error_when_the_request_fails(): void
    {
        Http::preventStrayRequests();
        Http::fake([
            'https://blog.laravel.com/feed' => Http::response('Server Error', 500),
        ]);
        $user = User::factory()->create();

        $response = $this->actingAs($user)
            ->from(route('feeds.index'))
            ->post(route('feeds.store'), [
                'url' => 'https://blog.laravel.com/feed',
            ]);

        $response->assertRedirect(route('feeds.index'));
        $response->assertSessionHasErrors([
            'url' => 'Unable to reach that feed. Please try again later.',
        ]);
        $this->assertDatabaseCount('feeds', 0);
        $this->assertDatabaseCount('feed_items', 0);
        $this->assertDatabaseCount('feed_user', 0);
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

    private function atomFeed(): string
    {
        return <<<'XML'
<?xml version="1.0" encoding="utf-8"?>
<feed xmlns="http://www.w3.org/2005/Atom">
    <title>Example Atom</title>
    <subtitle>Atom news</subtitle>
    <link href="https://example.com/" rel="alternate" />
    <logo>https://example.com/logo.png</logo>
    <entry>
        <title>Atom entry</title>
        <link href="https://example.com/posts/atom-entry" />
        <id>urn:uuid:1234</id>
        <summary>Atom summary.</summary>
        <published>2026-01-15T10:00:00Z</published>
    </entry>
</feed>
XML;
    }
}
