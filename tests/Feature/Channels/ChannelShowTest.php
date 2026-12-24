<?php

namespace Tests\Feature\Channels;

use App\Models\Channel;
use App\Models\User;
use App\Models\Video;
use Illuminate\Database\Eloquent\Factories\Sequence;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Inertia\Testing\AssertableInertia as Assert;
use Tests\TestCase;

class ChannelShowTest extends TestCase
{
    use RefreshDatabase;

    public function test_guests_are_redirected_to_the_login_page(): void
    {
        $channel = Channel::factory()->create();

        $response = $this->get(route('youtube.channels.show', $channel));

        $response->assertRedirect(route('login'));
    }

    public function test_users_can_view_their_channel_with_its_videos(): void
    {
        $user = User::factory()->create();
        $channel = Channel::factory()->create([
            'title' => 'Laravel',
            'description' => 'The Laravel framework channel.',
            'custom_url' => '@laravelphp',
            'thumbnail_url' => 'https://i.ytimg.com/channel.jpg',
            'banner_url' => 'https://yt3.googleusercontent.com/banner.jpg',
            'published_at' => '2011-05-01T00:00:00+00:00',
            'video_count' => 2000,
            'view_count' => 123456789,
            'subscribers_count' => 250000,
            'comment_count' => 4567,
        ]);
        $video = Video::factory()->for($channel)->create([
            'title' => 'Laravel 13 is here',
            'description' => 'What is new in Laravel 13.',
            'thumbnail_url' => 'https://i.ytimg.com/video.jpg',
            'duration' => 'PT4M13S',
            'tags' => ['Laravel', 'PHP'],
            'view_count' => 150000,
            'like_count' => 12000,
            'dislike_count' => 45,
            'comment_count' => 340,
            'is_short' => false,
            'is_embeddable' => true,
            'published_at' => '2026-01-15T10:00:00+00:00',
        ]);
        $user->channels()->attach($channel);

        $response = $this->actingAs($user)->get(route('youtube.channels.show', ['channel' => $channel->youtube_id]));

        $response->assertOk();
        $response->assertInertia(fn (Assert $page) => $page
            ->component('youtube/Channel')
            ->where('channel.id', $channel->id)
            ->where('channel.youtube_id', $channel->youtube_id)
            ->where('channel.title', 'Laravel')
            ->where('channel.description', 'The Laravel framework channel.')
            ->where('channel.custom_url', '@laravelphp')
            ->where('channel.thumbnail_url', 'https://i.ytimg.com/channel.jpg')
            ->where('channel.banner_url', 'https://yt3.googleusercontent.com/banner.jpg')
            ->where('channel.published_at', '2011-05-01T00:00:00+00:00')
            ->where('channel.video_count', 2000)
            ->where('channel.view_count', 123456789)
            ->where('channel.subscribers_count', 250000)
            ->where('channel.comment_count', 4567)
            ->where('channel.url', $channel->url)
            ->where('channel.videos_count', 1)
            ->where('counts.regular', 1)
            ->where('counts.shorts', 0)
            ->has('videos.data', 1)
            ->where('videos.data.0.id', $video->id)
            ->where('videos.data.0.youtube_id', $video->youtube_id)
            ->where('videos.data.0.title', 'Laravel 13 is here')
            ->where('videos.data.0.description', 'What is new in Laravel 13.')
            ->where('videos.data.0.thumbnail_url', 'https://i.ytimg.com/video.jpg')
            ->where('videos.data.0.url', 'https://www.youtube.com/watch?v='.$video->youtube_id)
            ->where('videos.data.0.duration', 'PT4M13S')
            ->where('videos.data.0.tags', ['Laravel', 'PHP'])
            ->where('videos.data.0.view_count', 150000)
            ->where('videos.data.0.like_count', 12000)
            ->where('videos.data.0.dislike_count', 45)
            ->where('videos.data.0.comment_count', 340)
            ->where('videos.data.0.is_short', false)
            ->where('videos.data.0.is_embeddable', true)
            ->where('videos.data.0.published_at', $video->published_at?->toIso8601String())
            ->where('filters.search', '')
            ->where('filters.tab', 'regular')
        );
    }

    public function test_channel_page_route_uses_the_youtube_id_instead_of_the_internal_id(): void
    {
        $user = User::factory()->create();
        $channel = Channel::factory()->create();
        $user->channels()->attach($channel);

        $this->actingAs($user)
            ->get('/youtube/channels/'.$channel->youtube_id)
            ->assertOk();

        $this->actingAs($user)
            ->get('/youtube/channels/'.$channel->id)
            ->assertNotFound();
    }

    public function test_users_can_switch_between_regular_videos_and_shorts_tabs(): void
    {
        $user = User::factory()->create();
        $channel = Channel::factory()->create();
        $regularVideo = Video::factory()->for($channel)->create([
            'title' => 'Regular video',
            'is_short' => false,
            'published_at' => now()->subDay(),
        ]);
        $shortVideo = Video::factory()->for($channel)->short()->create([
            'title' => 'Short video',
            'published_at' => now()->subDays(2),
        ]);
        $user->channels()->attach($channel);

        $regularResponse = $this->actingAs($user)->get(route('youtube.channels.show', $channel->youtube_id));

        $regularResponse->assertOk();
        $regularResponse->assertInertia(fn (Assert $page) => $page
            ->component('youtube/Channel')
            ->where('counts.regular', 1)
            ->where('counts.shorts', 1)
            ->has('videos.data', 1)
            ->where('videos.data.0.id', $regularVideo->id)
            ->where('filters.tab', 'regular')
        );

        $shortsResponse = $this->actingAs($user)->get(route('youtube.channels.show', [
            'channel' => $channel->youtube_id,
            'tab' => 'shorts',
        ]));

        $shortsResponse->assertOk();
        $shortsResponse->assertInertia(fn (Assert $page) => $page
            ->component('youtube/Channel')
            ->where('counts.regular', 1)
            ->where('counts.shorts', 1)
            ->has('videos.data', 1)
            ->where('videos.data.0.id', $shortVideo->id)
            ->where('videos.data.0.is_short', true)
            ->where('filters.tab', 'shorts')
        );
    }

    public function test_an_invalid_tab_falls_back_to_regular_videos(): void
    {
        $user = User::factory()->create();
        $channel = Channel::factory()->create();
        $regularVideo = Video::factory()->for($channel)->create();
        Video::factory()->for($channel)->short()->create();
        $user->channels()->attach($channel);

        $response = $this->actingAs($user)->get(route('youtube.channels.show', [
            'channel' => $channel->youtube_id,
            'tab' => 'invalid',
        ]));

        $response->assertOk();
        $response->assertInertia(fn (Assert $page) => $page
            ->component('youtube/Channel')
            ->has('videos.data', 1)
            ->where('videos.data.0.id', $regularVideo->id)
            ->where('filters.tab', 'regular')
        );
    }

    public function test_users_cannot_view_a_channel_they_have_not_added(): void
    {
        $user = User::factory()->create();
        $otherUser = User::factory()->create();
        $channel = Channel::factory()->create();
        $otherUser->channels()->attach($channel);

        $response = $this->actingAs($user)->get(route('youtube.channels.show', $channel));

        $response->assertNotFound();
    }

    public function test_videos_are_paginated_in_newest_first_order(): void
    {
        $user = User::factory()->create();
        $channel = Channel::factory()->create();
        $videos = Video::factory()
            ->count(15)
            ->for($channel)
            ->sequence(fn (Sequence $sequence): array => [
                'title' => sprintf('Video %02d', $sequence->index + 1),
                'published_at' => now()->subDays($sequence->index),
            ])
            ->create();
        $user->channels()->attach($channel);

        $firstPage = $this->actingAs($user)->get(route('youtube.channels.show', $channel->youtube_id));

        $firstPage->assertOk();
        $firstPage->assertInertia(fn (Assert $page) => $page
            ->component('youtube/Channel')
            ->has('videos.data', 12)
            ->where('videos.current_page', 1)
            ->where('videos.last_page', 2)
            ->where('videos.total', 15)
            ->where('videos.data.0.id', $videos->first()->id)
            ->where('videos.data.11.id', $videos->get(11)->id)
        );

        $this->assertSame([
            'pageName' => 'page',
            'previousPage' => null,
            'nextPage' => 2,
            'currentPage' => 1,
            'reset' => false,
        ], $firstPage->viewData('page')['scrollProps']['videos']);

        $secondPage = $this->actingAs($user)->get(route('youtube.channels.show', ['channel' => $channel->youtube_id, 'page' => 2]));

        $secondPage->assertOk();
        $secondPage->assertInertia(fn (Assert $page) => $page
            ->component('youtube/Channel')
            ->has('videos.data', 3)
            ->where('videos.current_page', 2)
            ->where('videos.data.0.id', $videos->get(12)->id)
            ->where('videos.data.2.id', $videos->get(14)->id)
        );
    }

    public function test_users_can_search_videos_by_title_or_description(): void
    {
        $user = User::factory()->create();
        $channel = Channel::factory()->create();
        $matchingTitle = Video::factory()->for($channel)->create([
            'title' => 'Laravel News',
            'description' => 'PHP frameworks',
            'published_at' => now()->subDay(),
        ]);
        $matchingDescription = Video::factory()->for($channel)->create([
            'title' => 'Framework Weekly',
            'description' => 'Laravel deep dives',
            'published_at' => now()->subDays(2),
        ]);
        Video::factory()->for($channel)->create([
            'title' => 'Cooking Show',
            'description' => 'Recipes',
        ]);
        $otherChannel = Channel::factory()->create();
        Video::factory()->for($otherChannel)->create([
            'title' => 'Laravel Daily',
            'description' => 'Laravel tips',
        ]);
        $user->channels()->attach($channel);

        $response = $this->actingAs($user)->get(route('youtube.channels.show', [
            'channel' => $channel->youtube_id,
            'search' => 'Laravel',
        ]));

        $response->assertOk();
        $response->assertInertia(fn (Assert $page) => $page
            ->component('youtube/Channel')
            ->has('videos.data', 2)
            ->where('videos.data.0.id', $matchingTitle->id)
            ->where('videos.data.1.id', $matchingDescription->id)
            ->where('filters.search', 'Laravel')
        );
    }
}
