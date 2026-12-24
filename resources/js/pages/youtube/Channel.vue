<script setup lang="ts">
import { Head, InfiniteScroll, Link, router } from '@inertiajs/vue3';
import {
    ArrowLeft,
    Clock,
    EllipsisVertical,
    Eye,
    FolderSync,
    MessageCircle,
    Play,
    RefreshCw,
    Search,
    ThumbsUp,
    TrashIcon,
    Users,
    Video,
} from '@lucide/vue';
import { computed, ref } from 'vue';
import Heading from '@/components/Heading.vue';
import { Badge } from '@/components/ui/badge';
import { Button } from '@/components/ui/button';
import { Card, CardContent, CardHeader } from '@/components/ui/card';
import {
    DropdownMenu,
    DropdownMenuContent,
    DropdownMenuGroup,
    DropdownMenuItem,
    DropdownMenuSeparator,
    DropdownMenuShortcut,
    DropdownMenuTrigger,
} from '@/components/ui/dropdown-menu';
import { Input } from '@/components/ui/input';
import { Spinner } from '@/components/ui/spinner';
import { formatCount, formatDuration, formatPublishedAt } from '@/lib/youtube';
import { index } from '@/routes/youtube';
import {
    refreshData,
    refreshVideos,
    show as channelShow,
} from '@/routes/youtube/channels';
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
    custom_url: string | null;
    thumbnail_url: string | null;
    banner_url: string | null;
    url: string;
    published_at: string | null;
    video_count: number | null;
    view_count: number | null;
    subscribers_count: number | null;
    comment_count: number | null;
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
    tags: string[] | null;
    view_count: number | null;
    like_count: number | null;
    dislike_count: number | null;
    comment_count: number | null;
    is_short: boolean;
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

type Tab = 'regular' | 'shorts';

const props = defineProps<{
    channel: Channel;
    videos: ScrollVideos;
    counts: {
        regular: number;
        shorts: number;
    };
    filters: {
        search: string;
        tab: Tab;
    };
}>();

const search = ref(props.filters.search ?? '');
const isRefreshingVideos = ref(false);
const isRefreshingChannelData = ref(false);
const activeTab = computed<Tab>(() => props.filters.tab ?? 'regular');

const visitChannel = (query: { search?: string; tab?: Tab } = {}) => {
    const tab = query.tab ?? activeTab.value;
    const searchQuery = query.search ?? search.value.trim();
    const params: Record<string, string> = {};

    if (searchQuery !== '') {
        params.search = searchQuery;
    }

    if (tab !== 'regular') {
        params.tab = tab;
    }

    router.get(channelShow.url(props.channel.youtube_id), params, {
        preserveState: true,
        preserveScroll: true,
        replace: true,
    });
};

const applySearch = () => {
    visitChannel();
};

const clearSearch = () => {
    search.value = '';
    visitChannel();
};

const setTab = (tab: Tab) => {
    if (tab === activeTab.value) {
        return;
    }

    visitChannel({ tab });
};

const refreshChannelVideos = () => {
    if (isRefreshingVideos.value) {
        return;
    }

    isRefreshingVideos.value = true;

    router.post(
        refreshVideos.url(props.channel.youtube_id),
        {},
        {
            preserveScroll: true,
            preserveState: true,
            onFinish: () => {
                isRefreshingVideos.value = false;
            },
        },
    );
};

const refreshChannelData = () => {
    if (isRefreshingChannelData.value) {
        return;
    }

    isRefreshingChannelData.value = true;

    router.post(
        refreshData.url(props.channel.youtube_id),
        {},
        {
            preserveScroll: true,
            preserveState: true,
            onFinish: () => {
                isRefreshingChannelData.value = false;
            },
        },
    );
};

const channelCustomUrl = computed<string | null>(() => {
    if (!props.channel.custom_url) {
        return null;
    }

    return `https://www.youtube.com/${props.channel.custom_url.replace(/^\/+/, '')}`;
});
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
                        <Play color="#ff0000" />
                        YouTube
                    </a>
                </Button>
                <DropdownMenu>
                    <DropdownMenuTrigger asChild>
                        <Button variant="outline">
                            <EllipsisVertical />
                        </Button>
                    </DropdownMenuTrigger>
                    <DropdownMenuContent align="end">
                        <DropdownMenuGroup>
                            <DropdownMenuItem
                                :disabled="isRefreshingChannelData"
                                @click="refreshChannelData"
                            >
                                <RefreshCw />
                                Refresh Channel
                            </DropdownMenuItem>
                            <DropdownMenuItem
                                :disabled="isRefreshingVideos"
                                @click="refreshChannelVideos"
                            >
                                <FolderSync />
                                Sync Videos
                            </DropdownMenuItem>
                        </DropdownMenuGroup>
                        <DropdownMenuSeparator />
                        <DropdownMenuGroup>
                            <DropdownMenuItem variant="destructive">
                                <TrashIcon />
                                Delete
                            </DropdownMenuItem>
                        </DropdownMenuGroup>
                    </DropdownMenuContent>
                </DropdownMenu>
            </div>
        </div>

        <Card class="overflow-hidden pt-0">
            <img
                v-if="channel.banner_url"
                :src="channel.banner_url"
                :alt="`${channel.title} banner`"
                class="h-32 w-full object-cover sm:h-40"
                loading="lazy"
            />

            <CardContent class="space-y-4">
                <div class="flex flex-wrap items-center gap-4">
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

                    <div class="min-w-0 flex-1">
                        <p class="font-medium">{{ channel.title }}</p>
                        <p class="truncate text-sm text-muted-foreground">
                            <a
                                v-if="channelCustomUrl"
                                :href="channelCustomUrl"
                                target="_blank"
                                rel="noopener noreferrer"
                                class="hover:underline"
                            >
                                {{ channel.custom_url }}
                            </a>
                            <span v-else>{{ channel.youtube_id }}</span>
                        </p>
                        <p
                            v-if="channelCustomUrl"
                            class="truncate font-mono text-xs text-muted-foreground"
                        >
                            ID: {{ channel.youtube_id }}
                        </p>
                    </div>

                    <div class="text-sm">
                        <p
                            v-if="channel.published_at"
                            class="text-sm text-muted-foreground"
                        >
                            Published:
                            {{ formatPublishedAt(channel.published_at) }}
                        </p>
                        <p
                            v-if="channel.synced_at"
                            class="text-muted-foreground"
                        >
                            Last Sync:
                            {{ formatPublishedAt(channel.synced_at) }}
                        </p>
                    </div>
                </div>

                <div class="grid gap-3 sm:grid-cols-4">
                    <div class="rounded-lg border p-3">
                        <p
                            class="flex items-center gap-1 text-xs text-muted-foreground"
                        >
                            <Users class="size-3" />
                            Subscribers
                        </p>
                        <p class="mt-1 font-medium">
                            {{ formatCount(channel.subscribers_count) }}
                        </p>
                    </div>
                    <div class="rounded-lg border p-3">
                        <p
                            class="flex items-center gap-1 text-xs text-muted-foreground"
                        >
                            <Eye class="size-3" />
                            Views
                        </p>
                        <p class="mt-1 font-medium">
                            {{ formatCount(channel.view_count) }}
                        </p>
                    </div>
                    <div class="rounded-lg border p-3">
                        <p
                            class="flex items-center gap-1 text-xs text-muted-foreground"
                        >
                            <Video class="size-3" />
                            Total Videos
                        </p>
                        <p class="mt-1 font-medium">
                            {{ formatCount(channel.video_count) }}
                        </p>
                    </div>
                    <div class="rounded-lg border p-3">
                        <p
                            class="flex items-center gap-1 text-xs text-muted-foreground"
                        >
                            <MessageCircle class="size-3" />
                            Comments
                        </p>
                        <p class="mt-1 font-medium">
                            {{ formatCount(channel.comment_count) }}
                        </p>
                    </div>
                </div>
            </CardContent>
        </Card>

        <Card>
            <CardHeader class="item-center flex justify-between border-b">
                <div
                    class="flex flex-wrap items-center gap-2"
                    role="tablist"
                    aria-label="Video type"
                >
                    <Button
                        role="tab"
                        size="sm"
                        :variant="activeTab === 'regular' ? 'default' : 'ghost'"
                        :aria-selected="activeTab === 'regular'"
                        @click="setTab('regular')"
                    >
                        Regular
                        <Badge variant="secondary">
                            {{ counts.regular }}
                        </Badge>
                    </Button>
                    <Button
                        role="tab"
                        size="sm"
                        :variant="activeTab === 'shorts' ? 'default' : 'ghost'"
                        :aria-selected="activeTab === 'shorts'"
                        @click="setTab('shorts')"
                    >
                        Shorts
                        <Badge variant="secondary">{{ counts.shorts }}</Badge>
                    </Button>
                </div>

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
                            :placeholder="
                                activeTab === 'shorts'
                                    ? 'Search shorts...'
                                    : 'Search videos...'
                            "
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
            </CardHeader>
            <CardContent class="space-y-4">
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
                                : activeTab === 'shorts'
                                  ? 'No shorts yet.'
                                  : 'No videos yet.'
                        }}
                    </p>
                    <p class="text-sm text-muted-foreground">
                        {{
                            filters.search
                                ? 'Try a different search term.'
                                : 'Refresh the channel videos to load videos from YouTube.'
                        }}
                    </p>
                </div>

                <InfiniteScroll v-else data="videos" :buffer="200" preserve-url>
                    <div class="grid gap-4 sm:grid-cols-2 xl:grid-cols-3">
                        <Link
                            v-for="video in videos.data"
                            :key="video.id"
                            :href="videoShow.url(video.youtube_id)"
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
                                <Badge
                                    v-if="video.is_short"
                                    class="absolute top-2 left-2"
                                >
                                    Shorts
                                </Badge>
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
                                <div
                                    v-if="video.tags && video.tags.length > 0"
                                    class="flex flex-wrap gap-1 pt-1"
                                >
                                    <span
                                        v-for="tag in video.tags.slice(0, 3)"
                                        :key="tag"
                                        class="rounded bg-muted px-1.5 py-0.5 text-xs text-muted-foreground"
                                    >
                                        #{{ tag }}
                                    </span>
                                </div>
                                <div
                                    class="mt-auto flex flex-wrap items-center gap-3 pt-2 text-xs text-muted-foreground"
                                >
                                    <span class="flex items-center gap-1">
                                        <Eye class="size-3" />
                                        {{ formatCount(video.view_count) }}
                                    </span>
                                    <span class="flex items-center gap-1">
                                        <ThumbsUp class="size-3" />
                                        {{ formatCount(video.like_count) }}
                                    </span>
                                    <span class="flex items-center gap-1">
                                        <MessageCircle class="size-3" />
                                        {{ formatCount(video.comment_count) }}
                                    </span>
                                    <span class="ml-auto">
                                        {{
                                            formatPublishedAt(
                                                video.published_at,
                                            )
                                        }}
                                    </span>
                                </div>
                            </div>
                        </Link>
                    </div>

                    <template #next="{ loading }">
                        <div v-if="loading" class="flex justify-center py-4">
                            <Spinner />
                        </div>
                    </template>
                </InfiniteScroll>
            </CardContent>
        </Card>
    </div>
</template>
