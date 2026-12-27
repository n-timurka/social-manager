<script setup lang="ts">
import { Head, InfiniteScroll, Link, router } from '@inertiajs/vue3';
import { ExternalLink, Package, RefreshCw, Rss, Video } from '@lucide/vue';
import type { Component } from 'vue';
import { computed, ref } from 'vue';
import Heading from '@/components/Heading.vue';
import { Badge } from '@/components/ui/badge';
import { Button } from '@/components/ui/button';
import { Card, CardContent } from '@/components/ui/card';
import { Spinner } from '@/components/ui/spinner';
import { dashboard } from '@/routes';
import { refresh as refreshContentRoute } from '@/routes/dashboard';

defineOptions({
    layout: {
        breadcrumbs: [
            {
                title: 'Dashboard',
                href: dashboard(),
            },
        ],
    },
});

type ContentType = 'video' | 'release' | 'feed_item';

type FeedItem = {
    type: ContentType;
    id: number;
    title: string;
    description: string | null;
    url: string | null;
    image_url: string | null;
    source: {
        id: number;
        name: string;
        url: string;
    };
    published_at: string;
};

type ScrollFeed = {
    data: FeedItem[];
    current_page: number;
    last_page: number;
    total: number;
};

const props = defineProps<{
    feed: ScrollFeed;
}>();

const typeMeta: Record<ContentType, { label: string; icon: Component }> = {
    video: { label: 'Video', icon: Video },
    release: { label: 'Release', icon: Package },
    feed_item: { label: 'Feed', icon: Rss },
};

const isRefreshing = ref(false);

const dayKey = (date: Date): string =>
    `${date.getFullYear()}-${String(date.getMonth() + 1).padStart(2, '0')}-${String(date.getDate()).padStart(2, '0')}`;

const dayLabel = (date: Date): string => {
    const today = new Date();
    const yesterday = new Date();
    yesterday.setDate(today.getDate() - 1);

    const key = dayKey(date);

    if (key === dayKey(today)) {
        return 'Today';
    }

    if (key === dayKey(yesterday)) {
        return 'Yesterday';
    }

    return date.toLocaleDateString(undefined, {
        weekday: 'long',
        year: 'numeric',
        month: 'long',
        day: 'numeric',
    });
};

const formatTime = (value: string): string =>
    new Date(value).toLocaleTimeString(undefined, {
        hour: '2-digit',
        minute: '2-digit',
    });

const groupedFeed = computed(() => {
    const groups = new Map<
        string,
        { key: string; label: string; items: FeedItem[] }
    >();

    for (const item of props.feed.data) {
        const date = new Date(item.published_at);
        const key = dayKey(date);
        const group = groups.get(key);

        if (group) {
            group.items.push(item);
        } else {
            groups.set(key, {
                key,
                label: dayLabel(date),
                items: [item],
            });
        }
    }

    return Array.from(groups.values());
});

const refreshContent = () => {
    if (isRefreshing.value) {
        return;
    }

    isRefreshing.value = true;

    router.post(
        refreshContentRoute.url(),
        {},
        {
            preserveScroll: true,
            onFinish: () => {
                isRefreshing.value = false;
            },
        },
    );
};
</script>

<template>
    <Head title="Dashboard" />

    <div
        class="flex h-full flex-1 flex-col gap-4 overflow-x-auto rounded-xl p-4"
    >
        <div class="grid items-start gap-4 lg:grid-cols-[minmax(0,1fr)_20rem]">
            <main class="min-w-0 space-y-4">
                <Heading
                    title="Content feed"
                    description="Latest updates from your channels, repositories, and feeds."
                />

                <Card v-if="feed.data.length === 0">
                    <CardContent
                        class="flex flex-col items-center gap-2 py-12 text-center"
                    >
                        <div
                            class="flex size-12 items-center justify-center rounded-full bg-muted"
                        >
                            <Rss class="size-6 text-muted-foreground" />
                        </div>
                        <p class="font-medium">No content yet.</p>
                        <p class="text-sm text-muted-foreground">
                            Add channels, repositories, or feeds, then refresh
                            your content to see their latest updates here.
                        </p>
                    </CardContent>
                </Card>

                <InfiniteScroll v-else data="feed" :buffer="200" preserve-url>
                    <div class="space-y-6">
                        <section
                            v-for="group in groupedFeed"
                            :key="group.key"
                            class="space-y-2"
                        >
                            <h2
                                class="text-sm font-medium text-muted-foreground"
                            >
                                {{ group.label }}
                            </h2>

                            <Card class="overflow-hidden py-0">
                                <div class="divide-y">
                                    <article
                                        v-for="item in group.items"
                                        :key="`${item.type}-${item.id}`"
                                        class="flex gap-3 p-3 sm:gap-4 sm:p-4"
                                    >
                                        <div
                                            class="hidden size-24 shrink-0 overflow-hidden rounded-lg border bg-muted sm:block"
                                        >
                                            <img
                                                v-if="item.image_url"
                                                :src="item.image_url"
                                                :alt="item.title"
                                                class="size-full object-cover"
                                                loading="lazy"
                                            />
                                            <div
                                                v-else
                                                class="flex size-full items-center justify-center"
                                            >
                                                <component
                                                    :is="
                                                        typeMeta[item.type].icon
                                                    "
                                                    class="size-7 text-muted-foreground"
                                                />
                                            </div>
                                        </div>

                                        <div class="min-w-0 flex-1 space-y-1.5">
                                            <div
                                                class="flex flex-wrap items-center gap-2 text-xs text-muted-foreground"
                                            >
                                                <Badge variant="secondary">
                                                    <component
                                                        :is="
                                                            typeMeta[item.type]
                                                                .icon
                                                        "
                                                        class="size-3"
                                                    />
                                                    {{
                                                        typeMeta[item.type]
                                                            .label
                                                    }}
                                                </Badge>
                                                <Link
                                                    :href="item.source.url"
                                                    class="font-medium hover:underline"
                                                >
                                                    {{ item.source.name }}
                                                </Link>
                                                <span aria-hidden="true">
                                                    ·
                                                </span>
                                                <time
                                                    :datetime="
                                                        item.published_at
                                                    "
                                                >
                                                    {{
                                                        formatTime(
                                                            item.published_at,
                                                        )
                                                    }}
                                                </time>
                                            </div>

                                            <h3
                                                class="leading-snug font-medium"
                                            >
                                                <a
                                                    v-if="item.url"
                                                    :href="item.url"
                                                    target="_blank"
                                                    rel="noopener noreferrer"
                                                    class="inline-flex items-start gap-1 hover:underline"
                                                >
                                                    {{ item.title }}
                                                    <ExternalLink
                                                        class="mt-0.5 size-3.5 shrink-0 text-muted-foreground"
                                                    />
                                                </a>
                                                <span v-else>
                                                    {{ item.title }}
                                                </span>
                                            </h3>

                                            <p
                                                v-if="item.description"
                                                class="line-clamp-3 text-sm whitespace-pre-line text-muted-foreground"
                                            >
                                                {{ item.description }}
                                            </p>
                                        </div>
                                    </article>
                                </div>
                            </Card>
                        </section>
                    </div>

                    <template #next="{ loading }">
                        <div v-if="loading" class="flex justify-center py-4">
                            <Spinner />
                        </div>
                    </template>
                </InfiniteScroll>
            </main>

            <aside class="space-y-4 lg:sticky lg:top-4">
                <Card>
                    <CardContent>
                        <Button
                            class="w-full"
                            :disabled="isRefreshing"
                            @click="refreshContent"
                        >
                            <RefreshCw
                                :class="{ 'animate-spin': isRefreshing }"
                            />
                            {{
                                isRefreshing
                                    ? 'Refreshing content...'
                                    : 'Refresh content'
                            }}
                        </Button>
                    </CardContent>
                </Card>
            </aside>
        </div>
    </div>
</template>
