<script setup lang="ts">
import { Head, Link } from '@inertiajs/vue3';
import {
    ArrowLeft,
    Clock,
    ExternalLink,
    Eye,
    MessageCircle,
    Play,
    ThumbsDown,
    ThumbsUp,
    Video as VideoIcon,
} from '@lucide/vue';
import Heading from '@/components/Heading.vue';
import { Badge } from '@/components/ui/badge';
import { Button } from '@/components/ui/button';
import { Card, CardContent } from '@/components/ui/card';
import { Separator } from '@/components/ui/separator';
import { formatCount, formatDuration, formatPublishedAt } from '@/lib/youtube';
import { index } from '@/routes/youtube';
import { show as channelShow } from '@/routes/youtube/channels';

defineOptions({
    layout: {
        breadcrumbs: [
            {
                title: 'YouTube',
                href: index(),
            },
            {
                title: 'Video',
                href: index(),
            },
        ],
    },
});

type VideoDetails = {
    id: number;
    youtube_id: string;
    title: string;
    description: string | null;
    thumbnail_url: string | null;
    url: string;
    duration: string | null;
    tags: string[] | null;
    view_count: number | null;
    like_count: number | null;
    dislike_count: number | null;
    comment_count: number | null;
    is_short: boolean;
    is_embeddable: boolean;
    published_at: string | null;
    synced_at: string | null;
    channel: {
        id: number;
        youtube_id: string;
        title: string;
        description: string | null;
        custom_url: string | null;
        thumbnail_url: string | null;
        banner_url: string | null;
        url: string;
        published_at: string | null;
        video_count: number | null;
        view_count: number | null;
        subscribers_count: number | null;
        comment_count: number | null;
    };
};

const props = defineProps<{
    video: VideoDetails;
}>();

const embedUrl = `https://www.youtube.com/embed/${props.video.youtube_id}`;
</script>

<template>
    <Head :title="video.title" />

    <div
        class="flex h-full flex-1 flex-col gap-4 overflow-x-auto rounded-xl p-4"
    >
        <div class="flex flex-wrap items-start justify-between gap-4">
            <div class="flex items-start gap-3">
                <Button variant="ghost" size="icon" as-child>
                    <Link
                        :href="channelShow.url(video.channel.youtube_id)"
                        aria-label="Back to channel"
                    >
                        <ArrowLeft />
                    </Link>
                </Button>
                <div class="space-y-1">
                    <Heading
                        :title="video.title"
                        :description="`Published ${formatPublishedAt(video.published_at)}`"
                    />
                    <Badge v-if="video.is_short">YouTube Short</Badge>
                </div>
            </div>

            <Button variant="outline" as-child>
                <a :href="video.url" target="_blank" rel="noopener noreferrer">
                    <ExternalLink />
                    Open on YouTube
                </a>
            </Button>
        </div>

        <div class="grid gap-4 lg:grid-cols-3">
            <div class="lg:col-span-2">
                <Card>
                    <CardContent class="space-y-4">
                        <div
                            v-if="video.is_embeddable"
                            class="aspect-video overflow-hidden rounded-lg bg-black"
                        >
                            <iframe
                                :src="embedUrl"
                                :title="video.title"
                                class="size-full"
                                allow="
                                    accelerometer;
                                    autoplay;
                                    clipboard-write;
                                    encrypted-media;
                                    gyroscope;
                                    picture-in-picture;
                                    web-share;
                                "
                                referrerpolicy="strict-origin-when-cross-origin"
                                allowfullscreen
                            />
                        </div>

                        <div
                            v-else
                            class="flex flex-col items-center gap-3 rounded-lg border bg-muted/40 p-6 text-center"
                        >
                            <img
                                v-if="video.thumbnail_url"
                                :src="video.thumbnail_url"
                                :alt="video.title"
                                class="aspect-video w-full max-w-md rounded-lg object-cover"
                            />
                            <div
                                v-else
                                class="flex h-40 w-full max-w-md items-center justify-center rounded-lg bg-muted"
                            >
                                <VideoIcon
                                    class="size-10 text-muted-foreground"
                                />
                            </div>
                            <p class="font-medium">
                                This video cannot be embedded.
                            </p>
                            <p class="text-sm text-muted-foreground">
                                Watch it directly on YouTube instead.
                            </p>
                            <Button as-child>
                                <a
                                    :href="video.url"
                                    target="_blank"
                                    rel="noopener noreferrer"
                                >
                                    <Play />
                                    Watch on YouTube
                                </a>
                            </Button>
                        </div>

                        <div class="space-y-2">
                            <h2 class="font-semibold">Description</h2>
                            <p
                                v-if="video.description"
                                class="text-sm whitespace-pre-line text-muted-foreground"
                            >
                                {{ video.description }}
                            </p>
                            <p v-else class="text-sm text-muted-foreground">
                                No description.
                            </p>
                        </div>

                        <div
                            v-if="video.tags && video.tags.length > 0"
                            class="space-y-2"
                        >
                            <h2 class="font-semibold">Tags</h2>
                            <div class="flex flex-wrap gap-1.5">
                                <Badge
                                    v-for="tag in video.tags"
                                    :key="tag"
                                    variant="secondary"
                                >
                                    #{{ tag }}
                                </Badge>
                            </div>
                        </div>
                    </CardContent>
                </Card>
            </div>

            <div class="space-y-4">
                <Card>
                    <CardContent class="space-y-4">
                        <Link
                            :href="channelShow.url(video.channel.youtube_id)"
                            class="flex items-center gap-3 rounded-lg border p-3 transition-colors hover:bg-muted/50"
                        >
                            <img
                                v-if="video.channel.thumbnail_url"
                                :src="video.channel.thumbnail_url"
                                :alt="video.channel.title"
                                class="size-10 shrink-0 rounded-full object-cover"
                            />
                            <div
                                v-else
                                class="flex size-10 shrink-0 items-center justify-center rounded-full bg-muted"
                            >
                                <VideoIcon
                                    class="size-5 text-muted-foreground"
                                />
                            </div>
                            <span class="min-w-0 flex-1">
                                <span
                                    class="block truncate text-sm font-medium"
                                >
                                    {{ video.channel.title }}
                                </span>
                                <span
                                    class="block truncate text-xs text-muted-foreground"
                                >
                                    {{
                                        video.channel.custom_url ??
                                        video.channel.youtube_id
                                    }}
                                </span>
                                <span
                                    v-if="
                                        video.channel.subscribers_count !== null
                                    "
                                    class="block truncate text-xs text-muted-foreground"
                                >
                                    {{
                                        formatCount(
                                            video.channel.subscribers_count,
                                        )
                                    }}
                                    subscribers
                                </span>
                            </span>
                        </Link>

                        <dl class="space-y-3 text-sm">
                            <div
                                class="flex items-center justify-between gap-3"
                            >
                                <dt class="text-muted-foreground">Views</dt>
                                <dd class="flex items-center gap-1 font-medium">
                                    <Eye class="size-4" />
                                    {{ formatCount(video.view_count) }}
                                </dd>
                            </div>
                            <div
                                class="flex items-center justify-between gap-3"
                            >
                                <dt class="text-muted-foreground">Likes</dt>
                                <dd class="flex items-center gap-1 font-medium">
                                    <ThumbsUp class="size-4" />
                                    {{ formatCount(video.like_count) }}
                                </dd>
                            </div>
                            <div
                                class="flex items-center justify-between gap-3"
                            >
                                <dt class="text-muted-foreground">Dislikes</dt>
                                <dd class="flex items-center gap-1 font-medium">
                                    <ThumbsDown class="size-4" />
                                    {{ formatCount(video.dislike_count) }}
                                </dd>
                            </div>
                            <div
                                class="flex items-center justify-between gap-3"
                            >
                                <dt class="text-muted-foreground">Comments</dt>
                                <dd class="flex items-center gap-1 font-medium">
                                    <MessageCircle class="size-4" />
                                    {{ formatCount(video.comment_count) }}
                                </dd>
                            </div>
                            <div
                                class="flex items-center justify-between gap-3"
                            >
                                <dt class="text-muted-foreground">Duration</dt>
                                <dd class="flex items-center gap-1 font-medium">
                                    <Clock class="size-4" />
                                    {{
                                        video.duration
                                            ? formatDuration(video.duration)
                                            : 'Unknown'
                                    }}
                                </dd>
                            </div>
                            <div
                                class="flex items-center justify-between gap-3"
                            >
                                <dt class="text-muted-foreground">Published</dt>
                                <dd class="font-medium">
                                    {{ formatPublishedAt(video.published_at) }}
                                </dd>
                            </div>
                            <div
                                class="flex items-center justify-between gap-3"
                            >
                                <dt class="text-muted-foreground">Type</dt>
                                <dd>
                                    <Badge
                                        :variant="
                                            video.is_short
                                                ? 'default'
                                                : 'secondary'
                                        "
                                    >
                                        {{
                                            video.is_short ? 'Short' : 'Regular'
                                        }}
                                    </Badge>
                                </dd>
                            </div>
                            <div
                                class="flex items-center justify-between gap-3"
                            >
                                <dt class="text-muted-foreground">
                                    Embeddable
                                </dt>
                                <dd>
                                    <Badge
                                        :variant="
                                            video.is_embeddable
                                                ? 'secondary'
                                                : 'outline'
                                        "
                                    >
                                        {{ video.is_embeddable ? 'Yes' : 'No' }}
                                    </Badge>
                                </dd>
                            </div>
                            <div
                                class="flex items-center justify-between gap-3"
                            >
                                <dt class="text-muted-foreground">Video ID</dt>
                                <dd
                                    class="truncate font-mono text-xs font-medium"
                                >
                                    {{ video.youtube_id }}
                                </dd>
                            </div>
                            <div
                                v-if="video.synced_at"
                                class="flex items-center justify-between gap-3"
                            >
                                <dt class="text-muted-foreground">Synced</dt>
                                <dd class="font-medium">
                                    {{ formatPublishedAt(video.synced_at) }}
                                </dd>
                            </div>
                        </dl>
                    </CardContent>
                </Card>
            </div>
        </div>
    </div>
</template>
