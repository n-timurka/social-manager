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
                'is_embeddable' => $video->is_embeddable,
                'published_at' => $video->published_at?->toIso8601String(),
                'synced_at' => $video->synced_at?->toIso8601String(),
                'channel' => [
                    'id' => $video->channel->id,
                    'youtube_id' => $video->channel->youtube_id,
                    'title' => $video->channel->title,
                    'thumbnail_url' => $video->channel->thumbnail_url,
                    'url' => $video->channel->url,
                ],
            ],
        ]);
    }
}
