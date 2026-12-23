<script setup lang="ts">
import { Head, InfiniteScroll, Link, router } from '@inertiajs/vue3';
import {
    ArrowLeft,
    Clock,
    Play,
    RefreshCw,
    Search,
    Video,
} from '@lucide/vue';
import { ref } from 'vue';
import Heading from '@/components/Heading.vue';
import { Badge } from '@/components/ui/badge';
import { Button } from '@/components/ui/button';
import { Card, CardContent } from '@/components/ui/card';
import { Input } from '@/components/ui/input';
import { Spinner } from '@/components/ui/spinner';
import { formatDuration, formatPublishedAt } from '@/lib/youtube';
import { index } from '@/routes/youtube';
import { refresh, show as channelShow } from '@/routes/youtube/channels';
import { show as videoShow } from '@/routes/youtube/videos';

defineOptions({
    layout: {
        breadcrumbs: [
            {
                title: 'YouTube',
                href: index(),
            },
            {
                title: 'Channel',
                href: index(),
            },
        ],
    },
});

type Channel = {
    id: number;
    youtube_id: string;
    title: string;
    description: string | null;
    thumbnail_url: string | null;
    url: string;
    synced_at: string | null;
    videos_count: number;
};

type VideoItem = {
    id: number;
    youtube_id: string;
    title: string;
    description: string | null;
    thumbnail_url: string | null;
    url: string;
    duration: string | null;
    is_embeddable: boolean;
    published_at: string | null;
    synced_at: string | null;
};

type ScrollVideos = {
    data: VideoItem[];
    current_page: number;
    last_page: number;
    total: number;
};

const props = defineProps<{
    channel: Channel;
    videos: ScrollVideos;
    filters: {
        search: string;
    };
}>();

const search = ref(props.filters.search ?? '');
const isRefreshing = ref(false);

const applySearch = () => {
    const query = search.value.trim();

    router.get(
        channelShow.url(props.channel.id),
        query === '' ? {} : { search: query },
        {
            preserveState: true,
            preserveScroll: true,
            replace: true,
        },
    );
};

const clearSearch = () => {
    search.value = '';
    applySearch();
};

const refreshChannel = () => {
    if (isRefreshing.value) {
        return;
    }

    isRefreshing.value = true;

    router.post(
        refresh.url(props.channel.id),
        {},
        {
            preserveScroll: true,
            preserveState: true,
            onFinish: () => {
                isRefreshing.value = false;
            },
        },
    );
};
</script>

<template>
    <Head :title="channel.title" />

    <div
        class="flex h-full flex-1 flex-col gap-4 overflow-x-auto rounded-xl p-4"
    >
        <div class="flex flex-wrap items-start justify-between gap-4">
            <div class="flex items-start gap-3">
                <Button variant="ghost" size="icon" as-child>
                    <Link :href="index()" aria-label="Back to channels">
                        <ArrowLeft />
                    </Link>
                </Button>
                <Heading
                    :title="channel.title"
                    :description="channel.description ?? 'No description.'"
                />
            </div>

            <div class="flex flex-wrap items-center gap-2">
                <Button variant="outline" as-child>
                    <a
                        :href="channel.url"
                        target="_blank"
                        rel="noopener noreferrer"
                    >
                        <Play />
                        Open on YouTube
                    </a>
                </Button>
                <Button :disabled="isRefreshing" @click="refreshChannel">
                    <Spinner v-if="isRefreshing" />
                    <RefreshCw v-else />
                    Refresh
                </Button>
            </div>
        </div>

        <Card>
            <CardContent class="flex flex-wrap items-center gap-4">
                <img
                    v-if="channel.thumbnail_url"
                    :src="channel.thumbnail_url"
                    :alt="channel.title"
                    class="size-16 shrink-0 rounded-full object-cover"
                />
                <div
                    v-else
                    class="flex size-16 shrink-0 items-center justify-center rounded-full bg-muted"
                >
                    <Video class="size-7 text-muted-foreground" />
                </div>

                <div class="min-w-0 flex-1 space-y-1">
                    <p class="font-medium">{{ channel.title }}</p>
                    <p class="truncate text-sm text-muted-foreground">
                        {{ channel.youtube_id }}
                    </p>
                </div>

                <div class="flex flex-wrap items-center gap-3 text-sm">
                    <Badge variant="secondary">
                        {{ channel.videos_count }}
                        {{ channel.videos_count === 1 ? 'video' : 'videos' }}
                    </Badge>
                    <span
                        v-if="channel.synced_at"
                        class="text-muted-foreground"
                    >
                        Synced {{ formatPublishedAt(channel.synced_at) }}
                    </span>
                </div>
            </CardContent>
        </Card>

        <Card>
            <CardContent class="space-y-4">
                <form
                    class="flex flex-wrap gap-2"
                    @submit.prevent="applySearch"
                >
                    <div class="relative min-w-56 flex-1">
                        <Search
                            class="pointer-events-none absolute top-1/2 left-3 size-4 -translate-y-1/2 text-muted-foreground"
                        />
                        <Input
                            v-model="search"
                            type="search"
                            placeholder="Search videos..."
                            class="pl-9"
                            aria-label="Search videos"
                        />
                    </div>
                    <Button type="submit" variant="secondary">Search</Button>
                    <Button
                        v-if="filters.search"
                        type="button"
                        variant="ghost"
                        @click="clearSearch"
                    >
                        Clear
                    </Button>
                </form>

                <div
                    v-if="videos.data.length === 0"
                    class="flex flex-col items-center gap-2 py-12 text-center"
                >
                    <div
                        class="flex size-12 items-center justify-center rounded-full bg-muted"
                    >
                        <Video class="size-6 text-muted-foreground" />
                    </div>
                    <p class="font-medium">
                        {{
                            filters.search
                                ? 'No videos match your search.'
                                : 'No videos yet.'
                        }}
                    </p>
                    <p class="text-sm text-muted-foreground">
                        {{
                            filters.search
                                ? 'Try a different search term.'
                                : 'Refresh the channel to load videos from YouTube.'
                        }}
                    </p>
                </div>

                <InfiniteScroll
                    v-else
                    data="videos"
                    :buffer="200"
                    preserve-url
                >
                    <div class="grid gap-4 sm:grid-cols-2 xl:grid-cols-3">
                        <Link
                            v-for="video in videos.data"
                            :key="video.id"
                            :href="videoShow.url(video.id)"
                            class="flex flex-col overflow-hidden rounded-lg border transition-colors hover:bg-muted/50"
                        >
                            <div
                                class="relative aspect-video overflow-hidden bg-muted"
                            >
                                <img
                                    v-if="video.thumbnail_url"
                                    :src="video.thumbnail_url"
                                    :alt="video.title"
                                    class="size-full object-cover"
                                    loading="lazy"
                                />
                                <div
                                    v-else
                                    class="flex size-full items-center justify-center"
                                >
                                    <Video
                                        class="size-8 text-muted-foreground"
                                    />
                                </div>
                                <span
                                    v-if="video.duration"
                                    class="absolute right-2 bottom-2 flex items-center gap-1 rounded bg-black/80 px-1.5 py-0.5 text-xs font-medium text-white"
                                >
                                    <Clock class="size-3" />
                                    {{ formatDuration(video.duration) }}
                                </span>
                            </div>

                            <div class="flex flex-1 flex-col gap-1 p-3">
                                <p class="line-clamp-2 font-medium">
                                    {{ video.title }}
                                </p>
                                <p
                                    v-if="video.description"
                                    class="line-clamp-2 text-sm text-muted-foreground"
                                >
                                    {{ video.description }}
                                </p>
                                <p
                                    class="mt-auto pt-1 text-xs text-muted-foreground"
                                >
                                    {{ formatPublishedAt(video.published_at) }}
                                </p>
                            </div>
                        </Link>
                    </div>

                    <template #next="{ loading }">
                        <div
                            v-if="loading"
                            class="flex justify-center py-4"
                        >
                            <Spinner />
                        </div>
                    </template>
                </InfiniteScroll>
            </CardContent>
        </Card>
    </div>
</template>
