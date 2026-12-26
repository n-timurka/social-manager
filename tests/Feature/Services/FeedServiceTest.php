<?php

namespace Tests\Feature\Services;

use App\Services\FeedException;
use App\Services\FeedService;
use Illuminate\Http\Client\Request;
use Illuminate\Support\Facades\Http;
use Tests\TestCase;

class FeedServiceTest extends TestCase
{
    public function test_fetch_maps_an_rss_feed_and_its_items(): void
    {
        Http::preventStrayRequests();
        Http::fake([
            'https://blog.laravel.com/feed' => Http::response($this->rssFeed(), 200, [
                'Content-Type' => 'application/rss+xml; charset=UTF-8',
            ]),
        ]);

        $result = (new FeedService)->fetch('https://blog.laravel.com/feed');

        $this->assertSame([
            'url' => 'https://blog.laravel.com/feed',
            'website_url' => 'https://blog.laravel.com',
            'title' => 'Laravel Blog',
            'description' => 'News & updates from the Laravel team.',
            'type' => 'rss',
            'image_url' => 'https://blog.laravel.com/logo.png',
        ], $result['feed'] ?? null);

        $this->assertSame([
            [
                'guid' => 'https://blog.laravel.com/first',
                'title' => 'First post',
                'url' => 'https://blog.laravel.com/first',
                'summary' => 'Hello world & friends.',
                'author' => 'Taylor',
                'image_url' => 'https://blog.laravel.com/first.png',
                'published_at' => '2026-01-15T10:00:00+00:00',
            ],
            [
                'guid' => 'https://blog.laravel.com/second',
                'title' => 'Second post',
                'url' => 'https://blog.laravel.com/second',
                'summary' => 'More content.',
                'author' => null,
                'image_url' => 'https://blog.laravel.com/second.jpg',
                'published_at' => '2026-01-16T10:00:00+00:00',
            ],
        ], $result['items']->all() ?? null);

        Http::assertSent(fn (Request $request): bool => $request->url() === 'https://blog.laravel.com/feed'
            && $request->hasHeader('Accept')
            && $request->hasHeader('User-Agent'));
    }

    public function test_fetch_discovers_and_loads_an_atom_feed_from_a_website_page(): void
    {
        Http::preventStrayRequests();
        Http::fake([
            'https://example.com' => Http::response(
                '<!doctype html><html><head><link rel="alternate" type="application/atom+xml" title="Atom" href="/atom.xml"></head><body></body></html>',
                200,
                ['Content-Type' => 'text/html; charset=UTF-8'],
            ),
            'https://example.com/atom.xml' => Http::response($this->atomFeed(), 200, [
                'Content-Type' => 'application/atom+xml',
            ]),
        ]);

        $result = (new FeedService)->fetch('example.com');

        $this->assertSame([
            'url' => 'https://example.com/atom.xml',
            'website_url' => 'https://example.com/',
            'title' => 'Example Atom',
            'description' => 'Atom news',
            'type' => 'atom',
            'image_url' => 'https://example.com/logo.png',
        ], $result['feed'] ?? null);

        $this->assertSame([
            [
                'guid' => 'urn:uuid:1234',
                'title' => 'Atom entry',
                'url' => 'https://example.com/posts/atom-entry',
                'summary' => 'Atom summary.',
                'author' => 'Jane',
                'image_url' => null,
                'published_at' => '2026-01-15T10:00:00+00:00',
            ],
            [
                'guid' => 'https://example.com/posts/second',
                'title' => null,
                'url' => 'https://example.com/posts/second',
                'summary' => 'Only update',
                'author' => null,
                'image_url' => null,
                'published_at' => '2026-01-16T10:00:00+00:00',
            ],
        ], $result['items']->all() ?? null);

        Http::assertSentCount(2);
    }

    public function test_find_resolves_a_relative_discovered_feed_url(): void
    {
        Http::preventStrayRequests();
        Http::fake([
            'https://example.com/blog/' => Http::response(
                '<html><head><link rel="alternate" type="application/rss+xml" href="feed.xml"></head></html>',
                200,
                ['Content-Type' => 'text/html'],
            ),
            'https://example.com/blog/feed.xml' => Http::response($this->rssFeed(), 200, [
                'Content-Type' => 'application/rss+xml',
            ]),
        ]);

        $feed = (new FeedService)->find('https://example.com/blog/');

        $this->assertSame('https://example.com/blog/feed.xml', $feed['url'] ?? null);
        $this->assertSame('Laravel Blog', $feed['title'] ?? null);
    }

    public function test_find_returns_null_for_invalid_urls(): void
    {
        Http::preventStrayRequests();

        $service = new FeedService;

        $this->assertNull($service->find(''));
        $this->assertNull($service->find('not a url'));
        $this->assertNull($service->find('ftp://example.com/feed.xml'));
        Http::assertNothingSent();
    }

    public function test_find_returns_null_when_the_feed_does_not_exist(): void
    {
        Http::preventStrayRequests();
        Http::fake([
            'https://example.com/missing' => Http::response('Not Found', 404),
        ]);

        $this->assertNull((new FeedService)->find('https://example.com/missing'));
    }

    public function test_find_returns_null_for_html_without_a_feed_link(): void
    {
        Http::preventStrayRequests();
        Http::fake([
            'https://example.com' => Http::response('<html><head></head><body>No feed here</body></html>', 200, [
                'Content-Type' => 'text/html',
            ]),
        ]);

        $this->assertNull((new FeedService)->find('https://example.com'));
    }

    public function test_items_returns_an_empty_collection_when_the_feed_is_not_found(): void
    {
        Http::preventStrayRequests();
        Http::fake([
            'https://example.com/missing' => Http::response('Not Found', 404),
        ]);

        $this->assertTrue((new FeedService)->items('https://example.com/missing')->isEmpty());
    }

    public function test_requests_throw_a_feed_exception_when_the_feed_is_unreachable(): void
    {
        Http::preventStrayRequests();
        Http::fake([
            'https://example.com/feed' => Http::response('Server Error', 500),
        ]);

        $service = new FeedService;

        try {
            $service->find('https://example.com/feed');
            $this->fail('Expected FeedException was not thrown.');
        } catch (FeedException $exception) {
            $this->assertSame('Unable to reach that feed. Please try again later.', $exception->getMessage());
        }

        $this->expectException(FeedException::class);
        $this->expectExceptionMessage('Unable to reach that feed. Please try again later.');

        $service->items('https://example.com/feed');
    }

    private function rssFeed(): string
    {
        return <<<'XML'
<?xml version="1.0" encoding="UTF-8"?>
<rss version="2.0" xmlns:content="http://purl.org/rss/1.0/modules/content/" xmlns:dc="http://purl.org/dc/elements/1.1/">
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
            <content:encoded><![CDATA[<p>More <img src="https://blog.laravel.com/second.jpg"> content.</p>]]></content:encoded>
            <pubDate>Fri, 16 Jan 2026 10:00:00 GMT</pubDate>
        </item>
        <item>
            <description>No identity</description>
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
    <link href="https://example.com/atom.xml" rel="self" />
    <logo>https://example.com/logo.png</logo>
    <entry>
        <title>Atom entry</title>
        <link href="https://example.com/posts/atom-entry" />
        <id>urn:uuid:1234</id>
        <summary type="html">&lt;p&gt;Atom summary.&lt;/p&gt;</summary>
        <published>2026-01-15T10:00:00Z</published>
        <author><name>Jane</name></author>
    </entry>
    <entry>
        <link href="https://example.com/posts/second" />
        <summary>Only update</summary>
        <updated>2026-01-16T10:00:00Z</updated>
    </entry>
    <entry>
        <summary>No identity</summary>
    </entry>
</feed>
XML;
    }
}
