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
            'thumbnail_url' => 'https://i.ytimg.com/channel.jpg',
        ]);
        $video = Video::factory()->for($channel)->create([
            'title' => 'Laravel 13 is here',
            'description' => "What is new in Laravel 13.\nRead the release notes.",
            'thumbnail_url' => 'https://i.ytimg.com/video.jpg',
            'duration' => 'PT1H2M3S',
            'is_embeddable' => true,
            'published_at' => '2026-01-15T10:00:00+00:00',
        ]);
        $user->channels()->attach($channel);

        $response = $this->actingAs($user)->get(route('youtube.videos.show', $video));

        $response->assertOk();
        $response->assertInertia(fn (Assert $page) => $page
            ->component('youtube/Video')
            ->where('video.id', $video->id)
            ->where('video.youtube_id', $video->youtube_id)
            ->where('video.title', 'Laravel 13 is here')
            ->where('video.description', "What is new in Laravel 13.\nRead the release notes.")
            ->where('video.thumbnail_url', 'https://i.ytimg.com/video.jpg')
            ->where('video.url', $video->url)
            ->where('video.duration', 'PT1H2M3S')
            ->where('video.is_embeddable', true)
            ->where('video.published_at', $video->published_at?->toIso8601String())
            ->where('video.synced_at', $video->synced_at?->toIso8601String())
            ->where('video.channel.id', $channel->id)
            ->where('video.channel.youtube_id', $channel->youtube_id)
            ->where('video.channel.title', 'Laravel')
            ->where('video.channel.thumbnail_url', 'https://i.ytimg.com/channel.jpg')
            ->where('video.channel.url', $channel->url)
        );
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
