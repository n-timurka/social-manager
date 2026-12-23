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
            'thumbnail_url' => 'https://i.ytimg.com/channel.jpg',
        ]);
        $video = Video::factory()->for($channel)->create([
            'title' => 'Laravel 13 is here',
            'description' => 'What is new in Laravel 13.',
            'thumbnail_url' => 'https://i.ytimg.com/video.jpg',
            'duration' => 'PT4M13S',
            'is_embeddable' => true,
            'published_at' => '2026-01-15T10:00:00+00:00',
        ]);
        $user->channels()->attach($channel);

        $response = $this->actingAs($user)->get(route('youtube.channels.show', $channel));

        $response->assertOk();
        $response->assertInertia(fn (Assert $page) => $page
            ->component('youtube/Channel')
            ->where('channel.id', $channel->id)
            ->where('channel.youtube_id', $channel->youtube_id)
            ->where('channel.title', 'Laravel')
            ->where('channel.description', 'The Laravel framework channel.')
            ->where('channel.thumbnail_url', 'https://i.ytimg.com/channel.jpg')
            ->where('channel.url', $channel->url)
            ->where('channel.videos_count', 1)
            ->has('videos.data', 1)
            ->where('videos.data.0.id', $video->id)
            ->where('videos.data.0.youtube_id', $video->youtube_id)
            ->where('videos.data.0.title', 'Laravel 13 is here')
            ->where('videos.data.0.description', 'What is new in Laravel 13.')
            ->where('videos.data.0.thumbnail_url', 'https://i.ytimg.com/video.jpg')
            ->where('videos.data.0.url', $video->url)
            ->where('videos.data.0.duration', 'PT4M13S')
            ->where('videos.data.0.is_embeddable', true)
            ->where('videos.data.0.published_at', $video->published_at?->toIso8601String())
            ->where('filters.search', '')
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

        $firstPage = $this->actingAs($user)->get(route('youtube.channels.show', $channel));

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

        $secondPage = $this->actingAs($user)->get(route('youtube.channels.show', ['channel' => $channel, 'page' => 2]));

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
            'channel' => $channel,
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
