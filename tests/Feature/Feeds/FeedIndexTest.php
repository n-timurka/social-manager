<?php

namespace Tests\Feature\Feeds;

use App\Models\Feed;
use App\Models\FeedItem;
use App\Models\User;
use Illuminate\Database\Eloquent\Factories\Sequence;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Inertia\Testing\AssertableInertia as Assert;
use Tests\TestCase;

class FeedIndexTest extends TestCase
{
    use RefreshDatabase;

    public function test_guests_are_redirected_to_the_login_page(): void
    {
        $response = $this->get(route('feeds.index'));

        $response->assertRedirect(route('login'));
    }

    public function test_users_only_see_their_own_feeds(): void
    {
        $user = User::factory()->create();
        $otherUser = User::factory()->create();
        $ownFeed = Feed::factory()->create([
            'url' => 'https://blog.laravel.com/feed',
            'website_url' => 'https://blog.laravel.com',
            'title' => 'Laravel Blog',
            'description' => 'News from the Laravel team.',
            'type' => 'rss',
            'image_url' => 'https://blog.laravel.com/logo.png',
            'synced_at' => '2026-01-15T10:00:00+00:00',
        ]);
        $otherFeed = Feed::factory()->create(['url' => 'https://other.example.com/feed']);
        $user->feeds()->attach($ownFeed);
        $otherUser->feeds()->attach($otherFeed);

        $response = $this->actingAs($user)->get(route('feeds.index'));

        $response->assertOk();
        $response->assertInertia(fn (Assert $page) => $page
            ->component('feeds/Index')
            ->has('feeds.data', 1)
            ->where('feeds.data.0.id', $ownFeed->id)
            ->where('feeds.data.0.url', 'https://blog.laravel.com/feed')
            ->where('feeds.data.0.website_url', 'https://blog.laravel.com')
            ->where('feeds.data.0.title', 'Laravel Blog')
            ->where('feeds.data.0.description', 'News from the Laravel team.')
            ->where('feeds.data.0.type', 'rss')
            ->where('feeds.data.0.image_url', 'https://blog.laravel.com/logo.png')
            ->where('feeds.data.0.synced_at', '2026-01-15T10:00:00+00:00')
            ->where('feeds.data.0.items_count', 0)
            ->where('filters.search', '')
        );
    }

    public function test_feeds_include_their_items_count(): void
    {
        $user = User::factory()->create();
        $otherUser = User::factory()->create();
        $feed = Feed::factory()->create();
        $otherFeed = Feed::factory()->create();
        FeedItem::factory()->count(2)->for($feed)->create();
        FeedItem::factory()->count(3)->for($otherFeed)->create();
        $user->feeds()->attach($feed);
        $otherUser->feeds()->attach($otherFeed);

        $response = $this->actingAs($user)->get(route('feeds.index'));

        $response->assertOk();
        $response->assertInertia(fn (Assert $page) => $page
            ->component('feeds/Index')
            ->has('feeds.data', 1)
            ->where('feeds.data.0.id', $feed->id)
            ->where('feeds.data.0.items_count', 2)
        );
    }

    public function test_users_can_search_their_feeds_by_title_url_website_or_description(): void
    {
        $user = User::factory()->create();
        $otherUser = User::factory()->create();
        $matchingTitle = Feed::factory()->create([
            'title' => 'Laravel Blog',
            'url' => 'https://one.example.com/feed',
            'website_url' => 'https://one.example.com',
            'description' => 'Framework news',
        ]);
        $matchingUrl = Feed::factory()->create([
            'title' => 'Other Blog',
            'url' => 'https://laravel.example.com/rss',
            'website_url' => 'https://laravel.example.com',
            'description' => 'Framework news',
        ]);
        $matchingWebsite = Feed::factory()->create([
            'title' => 'Another Blog',
            'url' => 'https://two.example.com/feed',
            'website_url' => 'https://laravel.com/blog',
            'description' => 'Framework news',
        ]);
        $matchingDescription = Feed::factory()->create([
            'title' => 'Fourth Blog',
            'url' => 'https://three.example.com/feed',
            'website_url' => 'https://three.example.com',
            'description' => 'All about Laravel releases.',
        ]);
        $unrelated = Feed::factory()->create([
            'title' => 'Cooking Blog',
            'url' => 'https://cooking.example.com/feed',
            'website_url' => 'https://cooking.example.com',
            'description' => 'Recipes and food.',
        ]);
        $otherUsersFeed = Feed::factory()->create([
            'title' => 'Laravel Blog',
            'url' => 'https://other.example.com/feed',
        ]);
        $user->feeds()->attach([
            $matchingTitle->id,
            $matchingUrl->id,
            $matchingWebsite->id,
            $matchingDescription->id,
            $unrelated->id,
        ]);
        $otherUser->feeds()->attach($otherUsersFeed);

        $response = $this->actingAs($user)->get(route('feeds.index', ['search' => 'Laravel']));

        $response->assertOk();
        $response->assertInertia(fn (Assert $page) => $page
            ->component('feeds/Index')
            ->has('feeds.data', 4)
            ->where('filters.search', 'Laravel')
        );
    }

    public function test_feeds_are_paginated(): void
    {
        $user = User::factory()->create();
        $feeds = Feed::factory()
            ->count(15)
            ->sequence(fn (Sequence $sequence): array => [
                'title' => sprintf('Feed %02d', $sequence->index + 1),
            ])
            ->create();
        $user->feeds()->attach($feeds);

        $firstPage = $this->actingAs($user)->get(route('feeds.index'));

        $firstPage->assertOk();
        $firstPage->assertInertia(fn (Assert $page) => $page
            ->component('feeds/Index')
            ->has('feeds.data', 12)
            ->where('feeds.current_page', 1)
            ->where('feeds.last_page', 2)
            ->where('feeds.total', 15)
            ->where('feeds.data.0.title', 'Feed 01')
            ->where('feeds.data.11.title', 'Feed 12')
        );

        $secondPage = $this->actingAs($user)->get(route('feeds.index', ['page' => 2]));

        $secondPage->assertOk();
        $secondPage->assertInertia(fn (Assert $page) => $page
            ->component('feeds/Index')
            ->has('feeds.data', 3)
            ->where('feeds.current_page', 2)
            ->where('feeds.data.0.title', 'Feed 13')
            ->where('feeds.data.2.title', 'Feed 15')
        );
    }

    public function test_pagination_links_keep_the_search_query(): void
    {
        $user = User::factory()->create();
        $feeds = Feed::factory()
            ->count(13)
            ->sequence(fn (Sequence $sequence): array => [
                'title' => sprintf('Laravel Feed %02d', $sequence->index + 1),
            ])
            ->create();
        $user->feeds()->attach($feeds);

        $response = $this->actingAs($user)->get(route('feeds.index', ['search' => 'Laravel']));

        $response->assertOk();
        $response->assertInertia(fn (Assert $page) => $page
            ->component('feeds/Index')
            ->where('feeds.total', 13)
            ->where(
                'feeds.next_page_url',
                route('feeds.index', ['search' => 'Laravel', 'page' => 2]),
            )
        );
    }
}
