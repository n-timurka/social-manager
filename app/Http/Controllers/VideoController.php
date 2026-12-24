<?php

namespace App\Http\Controllers;

use App\Models\User;
use App\Models\Video;
use Illuminate\Http\Request;
use Inertia\Inertia;
use Inertia\Response;

class VideoController extends Controller
{
    /**
     * Display the details of a video.
     */
    public function show(Request $request, Video $video): Response
    {
        /** @var User $user */
        $user = $request->user();

        abort_unless($user->channels()->whereKey($video->channel_id)->exists(), 404);

        $video->load('channel');

        return Inertia::render('youtube/Video', [
            'video' => [
                'id' => $video->id,
                'youtube_id' => $video->youtube_id,
                'title' => $video->title,
                'description' => $video->description,
                'thumbnail_url' => $video->thumbnail_url,
                'url' => $video->url,
                'duration' => $video->duration,
                'tags' => $video->tags,
                'view_count' => $video->view_count,
                'like_count' => $video->like_count,
                'dislike_count' => $video->dislike_count,
                'comment_count' => $video->comment_count,
                'is_short' => $video->is_short,
                'is_embeddable' => $video->is_embeddable,
                'published_at' => $video->published_at?->toIso8601String(),
                'synced_at' => $video->synced_at?->toIso8601String(),
                'channel' => [
                    'id' => $video->channel->id,
                    'youtube_id' => $video->channel->youtube_id,
                    'title' => $video->channel->title,
                    'description' => $video->channel->description,
                    'custom_url' => $video->channel->custom_url,
                    'thumbnail_url' => $video->channel->thumbnail_url,
                    'banner_url' => $video->channel->banner_url,
                    'url' => $video->channel->url,
                    'published_at' => $video->channel->published_at?->toIso8601String(),
                    'video_count' => $video->channel->video_count,
                    'view_count' => $video->channel->view_count,
                    'subscribers_count' => $video->channel->subscribers_count,
                    'comment_count' => $video->channel->comment_count,
                ],
            ],
        ]);
    }
}
