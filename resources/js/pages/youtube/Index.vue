<script setup lang="ts">
import { Head, Link, router } from '@inertiajs/vue3';
import {
    EllipsisVertical,
    Eye,
    FolderSync,
    Plus,
    RefreshCw,
    Search,
    Trash2,
    Users,
    Video,
} from '@lucide/vue';
import { ref } from 'vue';
import AddChannelModal from '@/components/AddChannelModal.vue';
import Heading from '@/components/Heading.vue';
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
import { formatCount } from '@/lib/youtube';
import { index } from '@/routes/youtube';
import {
    destroy,
    refreshData,
    refreshVideos,
    show,
} from '@/routes/youtube/channels';

defineOptions({
    layout: {
        breadcrumbs: [
            {
                title: 'YouTube',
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

type PaginationLink = {
    url: string | null;
    label: string;
    active: boolean;
};

type PaginatedChannels = {
    data: Channel[];
    current_page: number;
    last_page: number;
    from: number | null;
    to: number | null;
    total: number;
    links: PaginationLink[];
};

const props = defineProps<{
    channels: PaginatedChannels;
    filters: {
        search: string;
    };
}>();

const search = ref(props.filters.search ?? '');
const showAddChannelModal = ref(false);
const removingChannelYoutubeId = ref<string | null>(null);
const refreshingChannelDataYoutubeId = ref<string | null>(null);
const refreshingVideosYoutubeId = ref<string | null>(null);

const applySearch = () => {
    const query = search.value.trim();

    router.get(index.url(), query === '' ? {} : { search: query }, {
        preserveState: true,
        preserveScroll: true,
        replace: true,
    });
};

const clearSearch = () => {
    search.value = '';
    applySearch();
};

const removeChannel = (channel: Channel) => {
    if (removingChannelYoutubeId.value !== null) {
        return;
    }

    removingChannelYoutubeId.value = channel.youtube_id;

    router.delete(destroy.url(channel.youtube_id), {
        preserveScroll: true,
        onFinish: () => {
            removingChannelYoutubeId.value = null;
        },
    });
};

const refreshChannelData = (channel: Channel) => {
    if (refreshingChannelDataYoutubeId.value !== null) {
        return;
    }

    refreshingChannelDataYoutubeId.value = channel.youtube_id;

    router.post(
        refreshData.url(channel.youtube_id),
        {},
        {
            preserveScroll: true,
            onFinish: () => {
                refreshingChannelDataYoutubeId.value = null;
            },
        },
    );
};

const refreshChannelVideos = (channel: Channel) => {
    if (refreshingVideosYoutubeId.value !== null) {
        return;
    }

    refreshingVideosYoutubeId.value = channel.youtube_id;

    router.post(
        refreshVideos.url(channel.youtube_id),
        {},
        {
            preserveScroll: true,
            onFinish: () => {
                refreshingVideosYoutubeId.value = null;
            },
        },
    );
};

const paginationLabel = (label: string): string =>
    label.replaceAll('&laquo;', '«').replaceAll('&raquo;', '»');
</script>

<template>
    <Head title="YouTube" />

    <div
        class="flex h-full flex-1 flex-col gap-4 overflow-x-auto rounded-xl p-4"
    >
        <div class="flex flex-wrap items-start justify-between gap-4">
            <Heading
                title="YouTube"
                description="Manage the YouTube channels connected to your account."
            />

            <Button @click="showAddChannelModal = true">
                <Plus />
                Add channel
            </Button>
        </div>

        <Card>
            <CardHeader>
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
                            placeholder="Search your channels..."
                            class="pl-9"
                            aria-label="Search channels"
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
            <CardContent>
                <div
                    v-if="channels.data.length > 0"
                    class="grid gap-4 sm:grid-cols-2 xl:grid-cols-3"
                >
                    <div
                        v-for="channel in channels.data"
                        :key="channel.id"
                        class="relative flex flex-col gap-3 rounded-lg border p-4"
                    >
                        <div class="flex items-start gap-3">
                            <Link
                                v-if="channel.thumbnail_url"
                                :href="show.url(channel.youtube_id)"
                                class="shrink-0"
                            >
                                <img
                                    :src="channel.thumbnail_url"
                                    :alt="channel.title"
                                    class="size-14 rounded-full object-cover"
                                    loading="lazy"
                                />
                            </Link>
                            <div
                                v-else
                                class="flex size-14 shrink-0 items-center justify-center rounded-full bg-muted"
                            >
                                <Video class="size-6 text-muted-foreground" />
                            </div>

                            <div class="min-w-0 flex-1">
                                <Link
                                    :href="show.url(channel.youtube_id)"
                                    class="line-clamp-1 font-medium hover:underline"
                                >
                                    {{ channel.title }}
                                </Link>
                                <a
                                    :href="channel.url"
                                    target="_blank"
                                    rel="noopener noreferrer"
                                    class="line-clamp-1 text-xs text-muted-foreground hover:underline"
                                >
                                    {{
                                        channel.custom_url ?? channel.youtube_id
                                    }}
                                </a>
                                <p
                                    v-if="channel.description"
                                    class="mt-1 line-clamp-2 text-sm text-muted-foreground"
                                >
                                    {{ channel.description }}
                                </p>
                                <p
                                    v-else
                                    class="mt-1 text-sm text-muted-foreground"
                                >
                                    No description.
                                </p>
                            </div>
                        </div>

                        <div
                            class="flex flex-wrap items-center gap-3 text-xs text-muted-foreground"
                        >
                            <span class="flex items-center gap-1">
                                <Users class="size-3" />
                                {{ formatCount(channel.subscribers_count) }}
                                subscribers
                            </span>
                            <span class="flex items-center gap-1">
                                <Eye class="size-3" />
                                {{ formatCount(channel.view_count) }} views
                            </span>
                            <span class="flex items-center gap-1">
                                <Video class="size-3" />
                                {{ formatCount(channel.video_count) }} videos
                            </span>
                        </div>
                        <DropdownMenu>
                            <DropdownMenuTrigger asChild>
                                <Button variant="outline">
                                    <EllipsisVertical />
                                </Button>
                            </DropdownMenuTrigger>
                            <DropdownMenuContent align="center">
                                <DropdownMenuGroup>
                                    <DropdownMenuItem
                                        :disabled="
                                            refreshingChannelDataYoutubeId ===
                                            channel.youtube_id
                                        "
                                        @click="refreshChannelData(channel)"
                                    >
                                        <RefreshCw />
                                        Refresh Data
                                    </DropdownMenuItem>
                                    <DropdownMenuItem
                                        :disabled="
                                            refreshingVideosYoutubeId ===
                                            channel.youtube_id
                                        "
                                        @click="refreshChannelVideos(channel)"
                                    >
                                        <FolderSync />
                                        Sync Videos
                                    </DropdownMenuItem>
                                </DropdownMenuGroup>
                                <DropdownMenuSeparator />
                                <DropdownMenuGroup>
                                    <DropdownMenuItem
                                        variant="destructive"
                                        :disabled="
                                            removingChannelYoutubeId ===
                                            channel.youtube_id
                                        "
                                        @click="removeChannel(channel)"
                                    >
                                        <Trash2 />
                                        Delete
                                    </DropdownMenuItem>
                                </DropdownMenuGroup>
                            </DropdownMenuContent>
                        </DropdownMenu>
                    </div>
                </div>

                <div
                    v-else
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
                                ? 'No channels match your search.'
                                : 'No channels yet.'
                        }}
                    </p>
                    <p class="text-sm text-muted-foreground">
                        {{
                            filters.search
                                ? 'Try a different search term.'
                                : 'Add a YouTube channel to start tracking it.'
                        }}
                    </p>
                </div>

                <div
                    v-if="channels.last_page > 1"
                    class="flex flex-wrap items-center justify-between gap-3 border-t pt-4"
                >
                    <p class="text-sm text-muted-foreground">
                        Showing {{ channels.from }}–{{ channels.to }} of
                        {{ channels.total }}
                    </p>

                    <nav
                        class="flex flex-wrap items-center gap-1"
                        aria-label="Pagination"
                    >
                        <template
                            v-for="(link, linkIndex) in channels.links"
                            :key="`${linkIndex}-${link.label}`"
                        >
                            <Link
                                v-if="link.url"
                                :href="link.url"
                                preserve-scroll
                                preserve-state
                                class="inline-flex h-8 min-w-8 items-center justify-center rounded-md border px-3 text-sm transition-colors"
                                :class="
                                    link.active
                                        ? 'border-primary bg-primary text-primary-foreground'
                                        : 'hover:bg-accent hover:text-accent-foreground'
                                "
                            >
                                {{ paginationLabel(link.label) }}
                            </Link>
                            <span
                                v-else
                                class="inline-flex h-8 min-w-8 items-center justify-center rounded-md border px-3 text-sm text-muted-foreground opacity-50"
                            >
                                {{ paginationLabel(link.label) }}
                            </span>
                        </template>
                    </nav>
                </div>
            </CardContent>
        </Card>

        <AddChannelModal v-model:is-open="showAddChannelModal" />
    </div>
</template>
