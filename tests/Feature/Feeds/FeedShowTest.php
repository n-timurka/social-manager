<?php

namespace Tests\Feature\Feeds;

use App\Models\Feed;
use App\Models\FeedItem;
use App\Models\User;
use Illuminate\Database\Eloquent\Factories\Sequence;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Inertia\Testing\AssertableInertia as Assert;
use Tests\TestCase;

class FeedShowTest extends TestCase
{
    use RefreshDatabase;

    public function test_guests_are_redirected_to_the_login_page(): void
    {
        $feed = Feed::factory()->create();

        $response = $this->get(route('feeds.show', $feed));

        $response->assertRedirect(route('login'));
    }

    public function test_users_can_view_their_feed_with_its_items(): void
    {
        $user = User::factory()->create();
        $feed = Feed::factory()->create([
            'url' => 'https://blog.laravel.com/feed',
            'website_url' => 'https://blog.laravel.com',
            'title' => 'Laravel Blog',
            'description' => 'News from the Laravel team.',
            'type' => 'rss',
            'image_url' => 'https://blog.laravel.com/logo.png',
            'synced_at' => '2026-01-15T10:00:00+00:00',
        ]);
        $item = FeedItem::factory()->for($feed)->create([
            'guid' => 'https://blog.laravel.com/first',
            'title' => 'First post',
            'url' => 'https://blog.laravel.com/first',
            'summary' => 'Hello world.',
            'author' => 'Taylor',
            'image_url' => 'https://blog.laravel.com/first.png',
            'published_at' => '2026-01-15T10:00:00+00:00',
            'synced_at' => '2026-01-15T11:00:00+00:00',
        ]);
        $user->feeds()->attach($feed);

        $response = $this->actingAs($user)->get(route('feeds.show', $feed));

        $response->assertOk();
        $response->assertInertia(fn (Assert $page) => $page
            ->component('feeds/Show')
            ->where('feed.id', $feed->id)
            ->where('feed.url', 'https://blog.laravel.com/feed')
            ->where('feed.website_url', 'https://blog.laravel.com')
            ->where('feed.title', 'Laravel Blog')
            ->where('feed.description', 'News from the Laravel team.')
            ->where('feed.type', 'rss')
            ->where('feed.image_url', 'https://blog.laravel.com/logo.png')
            ->where('feed.synced_at', '2026-01-15T10:00:00+00:00')
            ->where('feed.items_count', 1)
            ->has('items.data', 1)
            ->where('items.data.0.id', $item->id)
            ->where('items.data.0.guid', 'https://blog.laravel.com/first')
            ->where('items.data.0.title', 'First post')
            ->where('items.data.0.url', 'https://blog.laravel.com/first')
            ->where('items.data.0.summary', 'Hello world.')
            ->where('items.data.0.author', 'Taylor')
            ->where('items.data.0.image_url', 'https://blog.laravel.com/first.png')
            ->where('items.data.0.published_at', '2026-01-15T10:00:00+00:00')
            ->where('items.data.0.synced_at', '2026-01-15T11:00:00+00:00')
            ->where('filters.search', '')
        );
    }

    public function test_users_cannot_view_a_feed_they_have_not_added(): void
    {
        $user = User::factory()->create();
        $otherUser = User::factory()->create();
        $feed = Feed::factory()->create();
        $otherUser->feeds()->attach($feed);

        $response = $this->actingAs($user)->get(route('feeds.show', $feed));

        $response->assertNotFound();
    }

    public function test_items_are_paginated_in_newest_first_order(): void
    {
        $user = User::factory()->create();
        $feed = Feed::factory()->create();
        $items = FeedItem::factory()
            ->count(15)
            ->for($feed)
            ->sequence(fn (Sequence $sequence): array => [
                'title' => sprintf('Item %02d', $sequence->index + 1),
                'published_at' => now()->subDays($sequence->index),
            ])
            ->create();
        $user->feeds()->attach($feed);

        $firstPage = $this->actingAs($user)->get(route('feeds.show', $feed));

        $firstPage->assertOk();
        $firstPage->assertInertia(fn (Assert $page) => $page
            ->component('feeds/Show')
            ->has('items.data', 10)
            ->where('items.current_page', 1)
            ->where('items.last_page', 2)
            ->where('items.total', 15)
            ->where('items.data.0.id', $items->first()->id)
            ->where('items.data.9.id', $items->get(9)->id)
        );

        $secondPage = $this->actingAs($user)->get(route('feeds.show', [
            'feed' => $feed->id,
            'page' => 2,
        ]));

        $secondPage->assertOk();
        $secondPage->assertInertia(fn (Assert $page) => $page
            ->component('feeds/Show')
            ->has('items.data', 5)
            ->where('items.current_page', 2)
            ->where('items.data.0.id', $items->get(10)->id)
            ->where('items.data.4.id', $items->get(14)->id)
        );
    }

    public function test_users_can_search_items_by_title_summary_or_author(): void
    {
        $user = User::factory()->create();
        $feed = Feed::factory()->create();
        $matchingTitle = FeedItem::factory()->for($feed)->create([
            'title' => 'Laravel 13 released',
            'summary' => 'General updates.',
            'author' => 'Taylor',
            'published_at' => now()->subDay(),
        ]);
        $matchingSummary = FeedItem::factory()->for($feed)->create([
            'title' => 'Weekly updates',
            'summary' => 'Includes Laravel news.',
            'author' => 'Taylor',
            'published_at' => now()->subDays(2),
        ]);
        $matchingAuthor = FeedItem::factory()->for($feed)->create([
            'title' => 'Community roundup',
            'summary' => 'General updates.',
            'author' => 'Laravel Team',
            'published_at' => now()->subDays(3),
        ]);
        FeedItem::factory()->for($feed)->create([
            'title' => 'Unrelated',
            'summary' => 'Something else.',
            'author' => 'Taylor',
            'published_at' => now()->subDays(4),
        ]);
        $user->feeds()->attach($feed);

        $response = $this->actingAs($user)->get(route('feeds.show', [
            'feed' => $feed->id,
            'search' => 'Laravel',
        ]));

        $response->assertOk();
        $response->assertInertia(fn (Assert $page) => $page
            ->component('feeds/Show')
            ->has('items.data', 3)
            ->where('items.data.0.id', $matchingTitle->id)
            ->where('items.data.1.id', $matchingSummary->id)
            ->where('items.data.2.id', $matchingAuthor->id)
            ->where('filters.search', 'Laravel')
        );
    }
}
