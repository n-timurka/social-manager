<script setup lang="ts">
import { Head, Link, router } from '@inertiajs/vue3';
import {
    ArrowLeft,
    Calendar,
    EllipsisVertical,
    ExternalLink,
    FolderSync,
    Globe,
    RefreshCw,
    Rss,
    Search,
    Trash2,
    User,
} from '@lucide/vue';
import { ref } from 'vue';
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
import { formatFeedDate, formatFeedDateTime, formatFeedType } from '@/lib/feed';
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
            {
                title: 'Feed',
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

type FeedItem = {
    id: number;
    guid: string;
    title: string | null;
    url: string | null;
    summary: string | null;
    author: string | null;
    image_url: string | null;
    published_at: string | null;
    synced_at: string | null;
};

type PaginationLink = {
    url: string | null;
    label: string;
    active: boolean;
};

type PaginatedItems = {
    data: FeedItem[];
    current_page: number;
    last_page: number;
    from: number | null;
    to: number | null;
    total: number;
    links: PaginationLink[];
};

const props = defineProps<{
    feed: Feed;
    items: PaginatedItems;
    filters: {
        search: string;
    };
}>();

const search = ref(props.filters.search ?? '');
const isRefreshingData = ref(false);
const isRefreshingItems = ref(false);
const isRemoving = ref(false);

const applySearch = () => {
    const query = search.value.trim();

    router.get(show.url(props.feed.id), query === '' ? {} : { search: query }, {
        preserveState: true,
        preserveScroll: true,
        replace: true,
    });
};

const clearSearch = () => {
    search.value = '';
    applySearch();
};

const refreshFeedData = () => {
    if (isRefreshingData.value) {
        return;
    }

    isRefreshingData.value = true;

    router.post(
        refreshData.url(props.feed.id),
        {},
        {
            preserveScroll: true,
            preserveState: true,
            onFinish: () => {
                isRefreshingData.value = false;
            },
        },
    );
};

const refreshFeedItems = () => {
    if (isRefreshingItems.value) {
        return;
    }

    isRefreshingItems.value = true;

    router.post(
        refreshItems.url(props.feed.id),
        {},
        {
            preserveScroll: true,
            preserveState: true,
            onFinish: () => {
                isRefreshingItems.value = false;
            },
        },
    );
};

const removeFeed = () => {
    if (isRemoving.value) {
        return;
    }

    isRemoving.value = true;

    router.delete(destroy.url(props.feed.id), {
        onFinish: () => {
            isRemoving.value = false;
        },
    });
};

const paginationLabel = (label: string): string =>
    label.replaceAll('&laquo;', '«').replaceAll('&raquo;', '»');
</script>

<template>
    <Head :title="feed.title ?? feed.url" />

    <div
        class="flex h-full flex-1 flex-col gap-4 overflow-x-auto rounded-xl p-4"
    >
        <div class="flex flex-wrap items-start justify-between gap-4">
            <div class="flex items-start gap-3">
                <Button variant="ghost" size="icon" as-child>
                    <Link :href="index()" aria-label="Back to feeds">
                        <ArrowLeft />
                    </Link>
                </Button>
                <Heading
                    :title="feed.title ?? feed.url"
                    :description="feed.description ?? 'No description.'"
                />
            </div>

            <div class="flex flex-wrap items-center gap-2">
                <Button variant="outline" as-child>
                    <a
                        :href="feed.website_url ?? feed.url"
                        target="_blank"
                        rel="noopener noreferrer"
                    >
                        <ExternalLink />
                        Website
                    </a>
                </Button>
                <Button
                    variant="outline"
                    :disabled="isRefreshingItems"
                    @click="refreshFeedItems"
                >
                    <FolderSync />
                    Sync items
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
                                :disabled="isRefreshingData"
                                @click="refreshFeedData"
                            >
                                <RefreshCw />
                                Refresh Data
                            </DropdownMenuItem>
                            <DropdownMenuItem
                                :disabled="isRefreshingItems"
                                @click="refreshFeedItems"
                            >
                                <FolderSync />
                                Sync Items
                            </DropdownMenuItem>
                        </DropdownMenuGroup>
                        <DropdownMenuSeparator />
                        <DropdownMenuGroup>
                            <DropdownMenuItem
                                variant="destructive"
                                :disabled="isRemoving"
                                @click="removeFeed"
                            >
                                <Trash2 />
                                Delete
                            </DropdownMenuItem>
                        </DropdownMenuGroup>
                    </DropdownMenuContent>
                </DropdownMenu>
            </div>
        </div>

        <Card>
            <CardContent class="space-y-4">
                <div class="flex flex-wrap items-center gap-4">
                    <img
                        v-if="feed.image_url"
                        :src="feed.image_url"
                        :alt="feed.title ?? feed.url"
                        class="size-16 shrink-0 rounded-lg object-cover"
                    />
                    <div
                        v-else
                        class="flex size-16 shrink-0 items-center justify-center rounded-lg bg-muted"
                    >
                        <Rss class="size-7 text-muted-foreground" />
                    </div>

                    <div class="min-w-0 flex-1">
                        <p class="font-medium">
                            {{ feed.title ?? 'Untitled feed' }}
                        </p>
                        <a
                            :href="feed.url"
                            target="_blank"
                            rel="noopener noreferrer"
                            class="flex items-center gap-1 truncate text-sm text-muted-foreground hover:underline"
                        >
                            <Rss class="size-3 shrink-0" />
                            {{ feed.url }}
                        </a>
                        <a
                            v-if="feed.website_url"
                            :href="feed.website_url"
                            target="_blank"
                            rel="noopener noreferrer"
                            class="flex items-center gap-1 truncate text-sm text-muted-foreground hover:underline"
                        >
                            <Globe class="size-3 shrink-0" />
                            {{ feed.website_url }}
                        </a>
                    </div>

                    <div class="text-sm">
                        <p v-if="feed.synced_at" class="text-muted-foreground">
                            Last Sync:
                            {{ formatFeedDateTime(feed.synced_at) }}
                        </p>
                    </div>
                </div>

                <div class="flex flex-wrap items-center gap-2">
                    <Badge variant="secondary">
                        {{ formatFeedType(feed.type) }}
                    </Badge>
                    <Badge variant="outline">
                        <Rss class="size-3" />
                        {{ formatCount(feed.items_count) }}
                        {{ feed.items_count === 1 ? 'item' : 'items' }}
                    </Badge>
                </div>
            </CardContent>
        </Card>

        <Card>
            <CardHeader
                class="flex flex-wrap items-center justify-between gap-3 border-b"
            >
                <div>
                    <p class="font-medium">Latest content</p>
                    <p class="text-sm text-muted-foreground">
                        {{ items.total }}
                        {{ items.total === 1 ? 'item' : 'items' }} from this
                        feed.
                    </p>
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
                            placeholder="Search items..."
                            class="pl-9"
                            aria-label="Search feed items"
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
                    v-if="items.data.length === 0"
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
                                ? 'No items match your search.'
                                : 'No items yet.'
                        }}
                    </p>
                    <p class="text-sm text-muted-foreground">
                        {{
                            filters.search
                                ? 'Try a different search term.'
                                : 'Sync items to load the latest content from this feed.'
                        }}
                    </p>
                </div>

                <div v-else class="space-y-3">
                    <article
                        v-for="item in items.data"
                        :key="item.id"
                        class="flex gap-4 rounded-lg border p-4"
                    >
                        <a
                            v-if="item.image_url && item.url"
                            :href="item.url"
                            target="_blank"
                            rel="noopener noreferrer"
                            class="hidden shrink-0 sm:block"
                        >
                            <img
                                :src="item.image_url"
                                :alt="item.title ?? 'Feed item'"
                                class="h-24 w-32 rounded-md object-cover"
                                loading="lazy"
                            />
                        </a>

                        <div class="min-w-0 flex-1 space-y-1.5">
                            <div class="flex items-start justify-between gap-3">
                                <a
                                    v-if="item.url"
                                    :href="item.url"
                                    target="_blank"
                                    rel="noopener noreferrer"
                                    class="font-medium hover:underline"
                                >
                                    {{ item.title ?? item.url }}
                                </a>
                                <span v-else class="font-medium">
                                    {{ item.title ?? 'Untitled item' }}
                                </span>

                                <Button
                                    v-if="item.url"
                                    variant="ghost"
                                    size="icon"
                                    class="shrink-0"
                                    as-child
                                >
                                    <a
                                        :href="item.url"
                                        target="_blank"
                                        rel="noopener noreferrer"
                                        :aria-label="`Open ${item.title ?? 'item'} in a new tab`"
                                    >
                                        <ExternalLink />
                                    </a>
                                </Button>
                            </div>

                            <p
                                v-if="item.summary"
                                class="line-clamp-3 text-sm text-muted-foreground"
                            >
                                {{ item.summary }}
                            </p>

                            <div
                                class="flex flex-wrap items-center gap-3 text-xs text-muted-foreground"
                            >
                                <span
                                    v-if="item.author"
                                    class="flex items-center gap-1"
                                >
                                    <User class="size-3" />
                                    {{ item.author }}
                                </span>
                                <span class="flex items-center gap-1">
                                    <Calendar class="size-3" />
                                    {{ formatFeedDate(item.published_at) }}
                                </span>
                            </div>
                        </div>
                    </article>
                </div>

                <div
                    v-if="items.last_page > 1"
                    class="flex flex-wrap items-center justify-between gap-3 border-t pt-4"
                >
                    <p class="text-sm text-muted-foreground">
                        Showing {{ items.from }}–{{ items.to }} of
                        {{ items.total }}
                    </p>

                    <nav
                        class="flex flex-wrap items-center gap-1"
                        aria-label="Pagination"
                    >
                        <template
                            v-for="(link, linkIndex) in items.links"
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
    </div>
</template>
