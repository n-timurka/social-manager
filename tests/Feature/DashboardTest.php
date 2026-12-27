<?php

namespace Tests\Feature;

use App\Models\Channel;
use App\Models\Feed;
use App\Models\FeedItem;
use App\Models\Release;
use App\Models\Repository;
use App\Models\User;
use App\Models\Video;
use Illuminate\Database\Eloquent\Factories\Sequence;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Inertia\Testing\AssertableInertia as Assert;
use Tests\TestCase;

class DashboardTest extends TestCase
{
    use RefreshDatabase;

    public function test_guests_are_redirected_to_the_login_page()
    {
        $response = $this->get(route('dashboard'));
        $response->assertRedirect(route('login'));
    }

    public function test_authenticated_users_can_visit_the_dashboard()
    {
        $user = User::factory()->create();
        $this->actingAs($user);

        $response = $this->get(route('dashboard'));
        $response->assertOk();
        $response->assertInertia(fn (Assert $page) => $page
            ->component('Dashboard')
            ->has('feed.data', 0)
            ->where('feed.total', 0)
        );
    }

    public function test_dashboard_feed_combines_latest_content_from_user_sources_newest_first(): void
    {
        $user = User::factory()->create();
        $otherUser = User::factory()->create();

        $channel = Channel::factory()->create([
            'youtube_id' => 'UC1234567890abcdefghijkl',
            'title' => 'Laravel',
        ]);
        $video = Video::factory()->for($channel)->create([
            'youtube_id' => 'video000001',
            'title' => 'Laravel 13 is here',
            'description' => 'What is new in Laravel 13.',
            'thumbnail_url' => 'https://i.ytimg.com/vi/video000001/hqdefault.jpg',
            'published_at' => '2026-01-15T10:00:00+00:00',
        ]);
        $user->channels()->attach($channel);

        $repository = Repository::factory()->create([
            'name' => 'laravel/framework',
        ]);
        $release = Release::factory()->for($repository)->create([
            'github_id' => 1001,
            'tag_name' => 'v12.0.0',
            'name' => 'Laravel 12',
            'url' => 'https://github.com/laravel/framework/releases/tag/v12.0.0',
            'body' => 'Release notes.',
            'author_avatar_url' => 'https://avatars.githubusercontent.com/u/463230?v=4',
            'published_at' => '2026-01-15T12:00:00+00:00',
        ]);
        $user->repositories()->attach($repository);

        $feed = Feed::factory()->create([
            'title' => 'Laravel Blog',
        ]);
        $feedItem = FeedItem::factory()->for($feed)->create([
            'guid' => 'https://blog.laravel.com/first',
            'title' => 'First post',
            'url' => 'https://blog.laravel.com/first',
            'summary' => 'Hello world.',
            'image_url' => 'https://blog.laravel.com/first.png',
            'published_at' => '2026-01-14T09:00:00+00:00',
        ]);
        $user->feeds()->attach($feed);

        $otherChannel = Channel::factory()->create();
        Video::factory()->for($otherChannel)->create([
            'published_at' => '2026-01-16T10:00:00+00:00',
        ]);
        $otherUser->channels()->attach($otherChannel);

        $response = $this->actingAs($user)->get(route('dashboard'));

        $response->assertOk();
        $response->assertInertia(fn (Assert $page) => $page
            ->component('Dashboard')
            ->has('feed.data', 3)
            ->where('feed.total', 3)
            ->where('feed.data.0.type', 'release')
            ->where('feed.data.0.id', $release->id)
            ->where('feed.data.0.title', 'Laravel 12')
            ->where('feed.data.0.description', 'Release notes.')
            ->where('feed.data.0.url', 'https://github.com/laravel/framework/releases/tag/v12.0.0')
            ->where('feed.data.0.image_url', 'https://avatars.githubusercontent.com/u/463230?v=4')
            ->where('feed.data.0.source.id', $repository->id)
            ->where('feed.data.0.source.name', 'laravel/framework')
            ->where('feed.data.0.source.url', route('repos.show', ['repository' => 'laravel/framework']))
            ->where('feed.data.0.published_at', '2026-01-15T12:00:00+00:00')
            ->where('feed.data.1.type', 'video')
            ->where('feed.data.1.id', $video->id)
            ->where('feed.data.1.title', 'Laravel 13 is here')
            ->where('feed.data.1.description', 'What is new in Laravel 13.')
            ->where('feed.data.1.url', 'https://www.youtube.com/watch?v=video000001')
            ->where('feed.data.1.image_url', 'https://i.ytimg.com/vi/video000001/hqdefault.jpg')
            ->where('feed.data.1.source.id', $channel->id)
            ->where('feed.data.1.source.name', 'Laravel')
            ->where('feed.data.1.source.url', route('youtube.channels.show', ['channel' => 'UC1234567890abcdefghijkl']))
            ->where('feed.data.1.published_at', '2026-01-15T10:00:00+00:00')
            ->where('feed.data.2.type', 'feed_item')
            ->where('feed.data.2.id', $feedItem->id)
            ->where('feed.data.2.title', 'First post')
            ->where('feed.data.2.description', 'Hello world.')
            ->where('feed.data.2.url', 'https://blog.laravel.com/first')
            ->where('feed.data.2.image_url', 'https://blog.laravel.com/first.png')
            ->where('feed.data.2.source.id', $feed->id)
            ->where('feed.data.2.source.name', 'Laravel Blog')
            ->where('feed.data.2.source.url', route('feeds.show', ['feed' => $feed->id]))
            ->where('feed.data.2.published_at', '2026-01-14T09:00:00+00:00')
        );
    }

    public function test_dashboard_feed_is_paginated_for_infinite_scrolling(): void
    {
        $user = User::factory()->create();
        $feed = Feed::factory()->create();

        FeedItem::factory()
            ->count(25)
            ->for($feed)
            ->sequence(fn (Sequence $sequence): array => [
                'published_at' => now()->subHours($sequence->index),
            ])
            ->create();
        $user->feeds()->attach($feed);

        $firstPage = $this->actingAs($user)->get(route('dashboard'));

        $firstPage->assertOk();
        $firstPage->assertInertia(fn (Assert $page) => $page
            ->component('Dashboard')
            ->has('feed.data', 20)
            ->where('feed.current_page', 1)
            ->where('feed.last_page', 2)
            ->where('feed.total', 25)
        );

        $secondPage = $this->actingAs($user)->get(route('dashboard', ['page' => 2]));

        $secondPage->assertOk();
        $secondPage->assertInertia(fn (Assert $page) => $page
            ->component('Dashboard')
            ->has('feed.data', 5)
            ->where('feed.current_page', 2)
            ->where('feed.total', 25)
        );
    }
}
