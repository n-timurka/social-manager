<?php

namespace Tests\Feature\Channels;

use App\Models\Channel;
use App\Models\User;
use App\Models\Video;
use Illuminate\Database\Eloquent\Factories\Sequence;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Inertia\Testing\AssertableInertia as Assert;
use Tests\TestCase;

class ChannelIndexTest extends TestCase
{
    use RefreshDatabase;

    public function test_guests_are_redirected_to_the_login_page(): void
    {
        $response = $this->get(route('youtube.index'));

        $response->assertRedirect(route('login'));
    }

    public function test_users_only_see_their_own_channels(): void
    {
        $user = User::factory()->create();
        $otherUser = User::factory()->create();
        $ownChannel = Channel::factory()->create([
            'title' => 'Own Channel',
            'description' => 'Own description',
            'custom_url' => '@ownchannel',
            'thumbnail_url' => 'https://i.ytimg.com/own.jpg',
            'banner_url' => 'https://yt3.googleusercontent.com/own-banner.jpg',
            'published_at' => '2020-01-01T00:00:00+00:00',
            'video_count' => 120,
            'view_count' => 500000,
            'subscribers_count' => 25000,
            'comment_count' => 900,
        ]);
        $otherChannel = Channel::factory()->create(['title' => 'Other Channel']);
        $user->channels()->attach($ownChannel);
        $otherUser->channels()->attach($otherChannel);

        $ownChannel->refresh();

        $response = $this->actingAs($user)->get(route('youtube.index'));

        $response->assertOk();
        $response->assertInertia(fn (Assert $page) => $page
            ->component('youtube/Index')
            ->has('channels.data', 1)
            ->where('channels.data.0.id', $ownChannel->id)
            ->where('channels.data.0.youtube_id', $ownChannel->youtube_id)
            ->where('channels.data.0.title', 'Own Channel')
            ->where('channels.data.0.description', 'Own description')
            ->where('channels.data.0.custom_url', '@ownchannel')
            ->where('channels.data.0.thumbnail_url', 'https://i.ytimg.com/own.jpg')
            ->where('channels.data.0.banner_url', 'https://yt3.googleusercontent.com/own-banner.jpg')
            ->where('channels.data.0.published_at', '2020-01-01T00:00:00+00:00')
            ->where('channels.data.0.video_count', 120)
            ->where('channels.data.0.view_count', 500000)
            ->where('channels.data.0.subscribers_count', 25000)
            ->where('channels.data.0.comment_count', 900)
            ->where('channels.data.0.url', $ownChannel->url)
            ->where('channels.data.0.synced_at', $ownChannel->synced_at?->toIso8601String())
            ->where('filters.search', '')
        );
    }

    public function test_channels_include_their_videos_count(): void
    {
        $user = User::factory()->create();
        $otherUser = User::factory()->create();
        $channel = Channel::factory()->create(['title' => 'Tracked Channel']);
        $otherChannel = Channel::factory()->create(['title' => 'Other Channel']);
        Video::factory()->count(2)->for($channel)->create();
        Video::factory()->count(3)->for($otherChannel)->create();
        $user->channels()->attach($channel);
        $otherUser->channels()->attach($otherChannel);

        $response = $this->actingAs($user)->get(route('youtube.index'));

        $response->assertOk();
        $response->assertInertia(fn (Assert $page) => $page
            ->component('youtube/Index')
            ->has('channels.data', 1)
            ->where('channels.data.0.title', 'Tracked Channel')
            ->where('channels.data.0.videos_count', 2)
        );
    }

    public function test_users_can_search_their_channels_by_title_or_description(): void
    {
        $user = User::factory()->create();
        $otherUser = User::factory()->create();
        $matchingTitle = Channel::factory()->create([
            'title' => 'Laravel News',
            'description' => 'PHP frameworks',
        ]);
        $matchingDescription = Channel::factory()->create([
            'title' => 'Framework Weekly',
            'description' => 'Laravel deep dives',
        ]);
        $unrelated = Channel::factory()->create([
            'title' => 'Cooking Show',
            'description' => 'Recipes',
        ]);
        $otherUsersMatchingChannel = Channel::factory()->create([
            'title' => 'Laravel Daily',
            'description' => 'Laravel tips',
        ]);
        $user->channels()->attach([$matchingTitle->id, $matchingDescription->id, $unrelated->id]);
        $otherUser->channels()->attach($otherUsersMatchingChannel);

        $response = $this->actingAs($user)->get(route('youtube.index', ['search' => 'Laravel']));

        $response->assertOk();
        $response->assertInertia(fn (Assert $page) => $page
            ->component('youtube/Index')
            ->has('channels.data', 2)
            ->where('channels.data.0.title', 'Framework Weekly')
            ->where('channels.data.1.title', 'Laravel News')
            ->where('filters.search', 'Laravel')
        );
    }

    public function test_channels_are_paginated(): void
    {
        $user = User::factory()->create();
        $channels = Channel::factory()
            ->count(15)
            ->sequence(fn (Sequence $sequence): array => [
                'title' => sprintf('Channel %02d', $sequence->index + 1),
            ])
            ->create();
        $user->channels()->attach($channels);

        $firstPage = $this->actingAs($user)->get(route('youtube.index'));

        $firstPage->assertOk();
        $firstPage->assertInertia(fn (Assert $page) => $page
            ->component('youtube/Index')
            ->has('channels.data', 12)
            ->where('channels.current_page', 1)
            ->where('channels.last_page', 2)
            ->where('channels.total', 15)
            ->where('channels.data.0.title', 'Channel 01')
            ->where('channels.data.11.title', 'Channel 12')
        );

        $secondPage = $this->actingAs($user)->get(route('youtube.index', ['page' => 2]));

        $secondPage->assertOk();
        $secondPage->assertInertia(fn (Assert $page) => $page
            ->component('youtube/Index')
            ->has('channels.data', 3)
            ->where('channels.current_page', 2)
            ->where('channels.data.0.title', 'Channel 13')
            ->where('channels.data.2.title', 'Channel 15')
        );
    }

    public function test_pagination_links_keep_the_search_query(): void
    {
        $user = User::factory()->create();
        $channels = Channel::factory()
            ->count(13)
            ->sequence(fn (Sequence $sequence): array => [
                'title' => sprintf('Laravel %02d', $sequence->index + 1),
            ])
            ->create();
        $user->channels()->attach($channels);

        $response = $this->actingAs($user)->get(route('youtube.index', ['search' => 'Laravel']));

        $response->assertOk();
        $response->assertInertia(fn (Assert $page) => $page
            ->component('youtube/Index')
            ->where('channels.total', 13)
            ->where(
                'channels.next_page_url',
                route('youtube.index', ['search' => 'Laravel', 'page' => 2]),
            )
        );
    }
}
