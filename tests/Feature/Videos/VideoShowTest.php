<?php

namespace Tests\Feature\Videos;

use App\Models\Channel;
use App\Models\User;
use App\Models\Video;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Inertia\Testing\AssertableInertia as Assert;
use Tests\TestCase;

class VideoShowTest extends TestCase
{
    use RefreshDatabase;

    public function test_guests_are_redirected_to_the_login_page(): void
    {
        $video = Video::factory()->create();

        $response = $this->get(route('youtube.videos.show', $video));

        $response->assertRedirect(route('login'));
    }

    public function test_users_can_view_details_of_a_video_from_their_channel(): void
    {
        $user = User::factory()->create();
        $channel = Channel::factory()->create([
            'title' => 'Laravel',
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
            'description' => "What is new in Laravel 13.\nRead the release notes.",
            'thumbnail_url' => 'https://i.ytimg.com/video.jpg',
            'duration' => 'PT1H2M3S',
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

        $response = $this->actingAs($user)->get(route('youtube.videos.show', ['video' => $video->youtube_id]));

        $response->assertOk();
        $response->assertInertia(fn (Assert $page) => $page
            ->component('youtube/Video')
            ->where('video.id', $video->id)
            ->where('video.youtube_id', $video->youtube_id)
            ->where('video.title', 'Laravel 13 is here')
            ->where('video.description', "What is new in Laravel 13.\nRead the release notes.")
            ->where('video.thumbnail_url', 'https://i.ytimg.com/video.jpg')
            ->where('video.url', 'https://www.youtube.com/watch?v='.$video->youtube_id)
            ->where('video.duration', 'PT1H2M3S')
            ->where('video.tags', ['Laravel', 'PHP'])
            ->where('video.view_count', 150000)
            ->where('video.like_count', 12000)
            ->where('video.dislike_count', 45)
            ->where('video.comment_count', 340)
            ->where('video.is_short', false)
            ->where('video.is_embeddable', true)
            ->where('video.published_at', $video->published_at?->toIso8601String())
            ->where('video.synced_at', $video->synced_at?->toIso8601String())
            ->where('video.channel.id', $channel->id)
            ->where('video.channel.youtube_id', $channel->youtube_id)
            ->where('video.channel.title', 'Laravel')
            ->where('video.channel.description', $channel->description)
            ->where('video.channel.custom_url', '@laravelphp')
            ->where('video.channel.thumbnail_url', 'https://i.ytimg.com/channel.jpg')
            ->where('video.channel.banner_url', 'https://yt3.googleusercontent.com/banner.jpg')
            ->where('video.channel.url', $channel->url)
            ->where('video.channel.published_at', '2011-05-01T00:00:00+00:00')
            ->where('video.channel.video_count', 2000)
            ->where('video.channel.view_count', 123456789)
            ->where('video.channel.subscribers_count', 250000)
            ->where('video.channel.comment_count', 4567)
        );
    }

    public function test_video_page_route_uses_the_youtube_id_instead_of_the_internal_id(): void
    {
        $user = User::factory()->create();
        $channel = Channel::factory()->create();
        $video = Video::factory()->for($channel)->create();
        $user->channels()->attach($channel);

        $this->actingAs($user)
            ->get('/youtube/videos/'.$video->youtube_id)
            ->assertOk();

        $this->actingAs($user)
            ->get('/youtube/videos/'.$video->id)
            ->assertNotFound();
    }

    public function test_video_details_report_when_a_video_cannot_be_embedded(): void
    {
        $user = User::factory()->create();
        $channel = Channel::factory()->create();
        $video = Video::factory()->for($channel)->notEmbeddable()->create();
        $user->channels()->attach($channel);

        $response = $this->actingAs($user)->get(route('youtube.videos.show', $video));

        $response->assertOk();
        $response->assertInertia(fn (Assert $page) => $page
            ->component('youtube/Video')
            ->where('video.is_embeddable', false)
        );
    }

    public function test_video_details_include_shorts_and_metadata(): void
    {
        $user = User::factory()->create();
        $channel = Channel::factory()->create();
        $video = Video::factory()->for($channel)->short()->create([
            'tags' => ['Laravel', 'Shorts'],
            'view_count' => 9000,
            'like_count' => 700,
            'dislike_count' => 10,
            'comment_count' => 12,
        ]);
        $user->channels()->attach($channel);

        $response = $this->actingAs($user)->get(route('youtube.videos.show', $video));

        $response->assertOk();
        $response->assertInertia(fn (Assert $page) => $page
            ->component('youtube/Video')
            ->where('video.is_short', true)
            ->where('video.tags', ['Laravel', 'Shorts'])
            ->where('video.view_count', 9000)
            ->where('video.like_count', 700)
            ->where('video.dislike_count', 10)
            ->where('video.comment_count', 12)
        );
    }

    public function test_users_cannot_view_a_video_from_a_channel_they_have_not_added(): void
    {
        $user = User::factory()->create();
        $otherUser = User::factory()->create();
        $channel = Channel::factory()->create();
        $video = Video::factory()->for($channel)->create();
        $otherUser->channels()->attach($channel);

        $response = $this->actingAs($user)->get(route('youtube.videos.show', $video));

        $response->assertNotFound();
    }
}
