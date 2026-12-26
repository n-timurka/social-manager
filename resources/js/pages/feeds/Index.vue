<script setup lang="ts">
import { Head, Link, router } from '@inertiajs/vue3';
import {
    EllipsisVertical,
    FolderSync,
    Globe,
    Plus,
    RefreshCw,
    Rss,
    Search,
    Trash2,
} from '@lucide/vue';
import { ref } from 'vue';
import AddFeedModal from '@/components/AddFeedModal.vue';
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
    DropdownMenuTrigger,
} from '@/components/ui/dropdown-menu';
import { Input } from '@/components/ui/input';
import { formatCount } from '@/lib/github';
import { formatFeedDate, formatFeedType } from '@/lib/feed';
import {
    destroy,
    index,
    refreshData,
    refreshItems,
    show,
} from '@/routes/feeds';

defineOptions({
    layout: {
        breadcrumbs: [
            {
                title: 'Feeds',
                href: index(),
            },
        ],
    },
});

type Feed = {
    id: number;
    url: string;
    website_url: string | null;
    title: string | null;
    description: string | null;
    type: string;
    image_url: string | null;
    synced_at: string | null;
    items_count: number;
};

type PaginationLink = {
    url: string | null;
    label: string;
    active: boolean;
};

type PaginatedFeeds = {
    data: Feed[];
    current_page: number;
    last_page: number;
    from: number | null;
    to: number | null;
    total: number;
    links: PaginationLink[];
};

const props = defineProps<{
    feeds: PaginatedFeeds;
    filters: {
        search: string;
    };
}>();

const search = ref(props.filters.search ?? '');
const showAddFeedModal = ref(false);
const removingFeedId = ref<number | null>(null);
const refreshingFeedDataId = ref<number | null>(null);
const refreshingItemsId = ref<number | null>(null);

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

const removeFeed = (feed: Feed) => {
    if (removingFeedId.value !== null) {
        return;
    }

    removingFeedId.value = feed.id;

    router.delete(destroy.url(feed.id), {
        preserveScroll: true,
        onFinish: () => {
            removingFeedId.value = null;
        },
    });
};

const refreshFeedData = (feed: Feed) => {
    if (refreshingFeedDataId.value !== null) {
        return;
    }

    refreshingFeedDataId.value = feed.id;

    router.post(
        refreshData.url(feed.id),
        {},
        {
            preserveScroll: true,
            onFinish: () => {
                refreshingFeedDataId.value = null;
            },
        },
    );
};

const refreshFeedItems = (feed: Feed) => {
    if (refreshingItemsId.value !== null) {
        return;
    }

    refreshingItemsId.value = feed.id;

    router.post(
        refreshItems.url(feed.id),
        {},
        {
            preserveScroll: true,
            onFinish: () => {
                refreshingItemsId.value = null;
            },
        },
    );
};

const paginationLabel = (label: string): string =>
    label.replaceAll('&laquo;', '«').replaceAll('&raquo;', '»');
</script>

<template>
    <Head title="Feeds" />

    <div
        class="flex h-full flex-1 flex-col gap-4 overflow-x-auto rounded-xl p-4"
    >
        <div class="flex flex-wrap items-start justify-between gap-4">
            <Heading
                title="Feeds"
                description="Track websites and blogs to get updates and new content."
            />

            <Button @click="showAddFeedModal = true">
                <Plus />
                Add feed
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
                            placeholder="Search your feeds..."
                            class="pl-9"
                            aria-label="Search feeds"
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
                    v-if="feeds.data.length > 0"
                    class="grid gap-4 sm:grid-cols-2 xl:grid-cols-3"
                >
                    <div
                        v-for="feed in feeds.data"
                        :key="feed.id"
                        class="relative flex flex-col gap-3 rounded-lg border p-4"
                    >
                        <div class="flex items-start gap-3">
                            <Link
                                v-if="feed.image_url"
                                :href="show.url(feed.id)"
                                class="shrink-0"
                            >
                                <img
                                    :src="feed.image_url"
                                    :alt="feed.title ?? feed.url"
                                    class="size-14 rounded-lg object-cover"
                                    loading="lazy"
                                />
                            </Link>
                            <div
                                v-else
                                class="flex size-14 shrink-0 items-center justify-center rounded-lg bg-muted"
                            >
                                <Rss class="size-6 text-muted-foreground" />
                            </div>

                            <div class="min-w-0 flex-1">
                                <Link
                                    :href="show.url(feed.id)"
                                    class="line-clamp-1 font-medium hover:underline"
                                >
                                    {{ feed.title ?? feed.url }}
                                </Link>
                                <a
                                    :href="feed.website_url ?? feed.url"
                                    target="_blank"
                                    rel="noopener noreferrer"
                                    class="line-clamp-1 text-xs text-muted-foreground hover:underline"
                                >
                                    {{ feed.website_url ?? feed.url }}
                                </a>
                                <p
                                    v-if="feed.description"
                                    class="mt-1 line-clamp-2 text-sm text-muted-foreground"
                                >
                                    {{ feed.description }}
                                </p>
                                <p
                                    v-else
                                    class="mt-1 text-sm text-muted-foreground"
                                >
                                    No description.
                                </p>
                            </div>
                        </div>

                        <div class="flex flex-wrap items-center gap-2">
                            <Badge variant="secondary">
                                {{ formatFeedType(feed.type) }}
                            </Badge>
                            <Badge v-if="feed.website_url" variant="outline">
                                <Globe class="size-3" />
                                Website
                            </Badge>
                        </div>

                        <div
                            class="flex flex-wrap items-center gap-3 text-xs text-muted-foreground"
                        >
                            <span class="flex items-center gap-1">
                                <Rss class="size-3" />
                                {{ formatCount(feed.items_count) }}
                                {{ feed.items_count === 1 ? 'item' : 'items' }}
                            </span>
                            <span>
                                Synced {{ formatFeedDate(feed.synced_at) }}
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
                                            refreshingFeedDataId === feed.id
                                        "
                                        @click="refreshFeedData(feed)"
                                    >
                                        <RefreshCw />
                                        Refresh Data
                                    </DropdownMenuItem>
                                    <DropdownMenuItem
                                        :disabled="
                                            refreshingItemsId === feed.id
                                        "
                                        @click="refreshFeedItems(feed)"
                                    >
                                        <FolderSync />
                                        Sync Items
                                    </DropdownMenuItem>
                                </DropdownMenuGroup>
                                <DropdownMenuSeparator />
                                <DropdownMenuGroup>
                                    <DropdownMenuItem
                                        variant="destructive"
                                        :disabled="removingFeedId === feed.id"
                                        @click="removeFeed(feed)"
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
                        <Rss class="size-6 text-muted-foreground" />
                    </div>
                    <p class="font-medium">
                        {{
                            filters.search
                                ? 'No feeds match your search.'
                                : 'No feeds yet.'
                        }}
                    </p>
                    <p class="text-sm text-muted-foreground">
                        {{
                            filters.search
                                ? 'Try a different search term.'
                                : 'Add a feed to start tracking its latest content.'
                        }}
                    </p>
                </div>

                <div
                    v-if="feeds.last_page > 1"
                    class="flex flex-wrap items-center justify-between gap-3 border-t pt-4"
                >
                    <p class="text-sm text-muted-foreground">
                        Showing {{ feeds.from }}–{{ feeds.to }} of
                        {{ feeds.total }}
                    </p>

                    <nav
                        class="flex flex-wrap items-center gap-1"
                        aria-label="Pagination"
                    >
                        <template
                            v-for="(link, linkIndex) in feeds.links"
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

        <AddFeedModal v-model:is-open="showAddFeedModal" />
    </div>
</template>
