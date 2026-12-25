<script setup lang="ts">
import { Head, Link, router } from '@inertiajs/vue3';
import {
    Archive,
    ArrowLeft,
    CircleDot,
    EllipsisVertical,
    ExternalLink,
    FolderSync,
    GitBranch,
    GitFork,
    Globe,
    Package,
    RefreshCw,
    Search,
    Scale,
    Star,
    Tag,
    Trash2,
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
import { formatCount, formatDateTime, formatPublishedAt } from '@/lib/github';
import {
    destroy,
    index,
    refreshData,
    refreshReleases,
    show,
} from '@/routes/repos';

defineOptions({
    layout: {
        breadcrumbs: [
            {
                title: 'Repositories',
                href: index(),
            },
            {
                title: 'Repository',
                href: index(),
            },
        ],
    },
});

type Repository = {
    id: number;
    github_id: number;
    name: string;
    url: string;
    description: string | null;
    language: string | null;
    license: string | null;
    default_branch: string | null;
    topics: string[] | null;
    avatar_url: string | null;
    homepage: string | null;
    is_archived: boolean;
    stars_count: number;
    forks_count: number;
    issues_count: number;
    watchers_count: number;
    pushed_at: string | null;
    github_created_at: string | null;
    synced_at: string | null;
    releases_count: number;
};

type ReleaseItem = {
    id: number;
    github_id: number;
    tag_name: string;
    name: string | null;
    url: string;
    body: string | null;
    author_login: string | null;
    author_avatar_url: string | null;
    is_prerelease: boolean;
    is_draft: boolean;
    assets_count: number;
    published_at: string | null;
    synced_at: string | null;
};

type PaginationLink = {
    url: string | null;
    label: string;
    active: boolean;
};

type PaginatedReleases = {
    data: ReleaseItem[];
    current_page: number;
    last_page: number;
    from: number | null;
    to: number | null;
    total: number;
    links: PaginationLink[];
};

const props = defineProps<{
    repository: Repository;
    releases: PaginatedReleases;
    filters: {
        search: string;
    };
}>();

const search = ref(props.filters.search ?? '');
const isRefreshingData = ref(false);
const isRefreshingReleases = ref(false);
const isRemoving = ref(false);

const applySearch = () => {
    const query = search.value.trim();

    router.get(
        show.url(props.repository.name),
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

const refreshRepositoryData = () => {
    if (isRefreshingData.value) {
        return;
    }

    isRefreshingData.value = true;

    router.post(
        refreshData.url(props.repository.name),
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

const refreshRepositoryReleases = () => {
    if (isRefreshingReleases.value) {
        return;
    }

    isRefreshingReleases.value = true;

    router.post(
        refreshReleases.url(props.repository.name),
        {},
        {
            preserveScroll: true,
            preserveState: true,
            onFinish: () => {
                isRefreshingReleases.value = false;
            },
        },
    );
};

const removeRepository = () => {
    if (isRemoving.value) {
        return;
    }

    isRemoving.value = true;

    router.delete(destroy.url(props.repository.name), {
        onFinish: () => {
            isRemoving.value = false;
        },
    });
};

const paginationLabel = (label: string): string =>
    label.replaceAll('&laquo;', '«').replaceAll('&raquo;', '»');
</script>

<template>
    <Head :title="repository.name" />

    <div
        class="flex h-full flex-1 flex-col gap-4 overflow-x-auto rounded-xl p-4"
    >
        <div class="flex flex-wrap items-start justify-between gap-4">
            <div class="flex items-start gap-3">
                <Button variant="ghost" size="icon" as-child>
                    <Link :href="index()" aria-label="Back to repositories">
                        <ArrowLeft />
                    </Link>
                </Button>
                <Heading
                    :title="repository.name"
                    :description="repository.description ?? 'No description.'"
                />
            </div>

            <div class="flex flex-wrap items-center gap-2">
                <Button variant="outline" as-child>
                    <a
                        :href="repository.url"
                        target="_blank"
                        rel="noopener noreferrer"
                    >
                        <ExternalLink />
                        GitHub
                    </a>
                </Button>
                <Button
                    variant="outline"
                    :disabled="isRefreshingReleases"
                    @click="refreshRepositoryReleases"
                >
                    <FolderSync />
                    Sync releases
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
                                @click="refreshRepositoryData"
                            >
                                <RefreshCw />
                                Refresh Data
                            </DropdownMenuItem>
                            <DropdownMenuItem
                                :disabled="isRefreshingReleases"
                                @click="refreshRepositoryReleases"
                            >
                                <FolderSync />
                                Sync Releases
                            </DropdownMenuItem>
                        </DropdownMenuGroup>
                        <DropdownMenuSeparator />
                        <DropdownMenuGroup>
                            <DropdownMenuItem
                                variant="destructive"
                                :disabled="isRemoving"
                                @click="removeRepository"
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
                        v-if="repository.avatar_url"
                        :src="repository.avatar_url"
                        :alt="repository.name"
                        class="size-16 shrink-0 rounded-lg object-cover"
                    />
                    <div
                        v-else
                        class="flex size-16 shrink-0 items-center justify-center rounded-lg bg-muted"
                    >
                        <GitBranch class="size-7 text-muted-foreground" />
                    </div>

                    <div class="min-w-0 flex-1">
                        <p class="font-medium">{{ repository.name }}</p>
                        <a
                            :href="repository.url"
                            target="_blank"
                            rel="noopener noreferrer"
                            class="truncate text-sm text-muted-foreground hover:underline"
                        >
                            {{ repository.url }}
                        </a>
                        <p
                            v-if="repository.homepage"
                            class="truncate text-sm text-muted-foreground"
                        >
                            <a
                                :href="repository.homepage"
                                target="_blank"
                                rel="noopener noreferrer"
                                class="inline-flex items-center gap-1 hover:underline"
                            >
                                <Globe class="size-3" />
                                {{ repository.homepage }}
                            </a>
                        </p>
                    </div>

                    <div class="text-sm">
                        <p
                            v-if="repository.github_created_at"
                            class="text-sm text-muted-foreground"
                        >
                            Created:
                            {{
                                formatPublishedAt(repository.github_created_at)
                            }}
                        </p>
                        <p
                            v-if="repository.pushed_at"
                            class="text-sm text-muted-foreground"
                        >
                            Last push:
                            {{ formatPublishedAt(repository.pushed_at) }}
                        </p>
                        <p
                            v-if="repository.synced_at"
                            class="text-muted-foreground"
                        >
                            Last Sync:
                            {{ formatPublishedAt(repository.synced_at) }}
                        </p>
                    </div>
                </div>

                <div class="flex flex-wrap items-center gap-2">
                    <Badge v-if="repository.language" variant="secondary">
                        {{ repository.language }}
                    </Badge>
                    <Badge v-if="repository.license" variant="secondary">
                        <Scale class="size-3" />
                        {{ repository.license }}
                    </Badge>
                    <Badge v-if="repository.default_branch" variant="outline">
                        <GitBranch class="size-3" />
                        {{ repository.default_branch }}
                    </Badge>
                    <Badge v-if="repository.is_archived" variant="outline">
                        <Archive class="size-3" />
                        Archived
                    </Badge>
                    <Badge
                        v-for="topic in repository.topics ?? []"
                        :key="topic"
                        variant="outline"
                    >
                        {{ topic }}
                    </Badge>
                </div>

                <div class="grid gap-3 sm:grid-cols-4">
                    <div class="rounded-lg border p-3">
                        <p
                            class="flex items-center gap-1 text-xs text-muted-foreground"
                        >
                            <Star class="size-3" />
                            Stars
                        </p>
                        <p class="mt-1 font-medium">
                            {{ formatCount(repository.stars_count) }}
                        </p>
                    </div>
                    <div class="rounded-lg border p-3">
                        <p
                            class="flex items-center gap-1 text-xs text-muted-foreground"
                        >
                            <GitFork class="size-3" />
                            Forks
                        </p>
                        <p class="mt-1 font-medium">
                            {{ formatCount(repository.forks_count) }}
                        </p>
                    </div>
                    <div class="rounded-lg border p-3">
                        <p
                            class="flex items-center gap-1 text-xs text-muted-foreground"
                        >
                            <CircleDot class="size-3" />
                            Open Issues
                        </p>
                        <p class="mt-1 font-medium">
                            {{ formatCount(repository.issues_count) }}
                        </p>
                    </div>
                    <div class="rounded-lg border p-3">
                        <p
                            class="flex items-center gap-1 text-xs text-muted-foreground"
                        >
                            <Tag class="size-3" />
                            Releases
                        </p>
                        <p class="mt-1 font-medium">
                            {{ formatCount(repository.releases_count) }}
                        </p>
                    </div>
                </div>
            </CardContent>
        </Card>

        <Card>
            <CardHeader
                class="flex flex-wrap items-center justify-between gap-3 border-b"
            >
                <div>
                    <p class="font-medium">Releases</p>
                    <p class="text-sm text-muted-foreground">
                        {{ releases.total }} released versions from GitHub.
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
                            placeholder="Search releases..."
                            class="pl-9"
                            aria-label="Search releases"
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
                    v-if="releases.data.length === 0"
                    class="flex flex-col items-center gap-2 py-12 text-center"
                >
                    <div
                        class="flex size-12 items-center justify-center rounded-full bg-muted"
                    >
                        <Package class="size-6 text-muted-foreground" />
                    </div>
                    <p class="font-medium">
                        {{
                            filters.search
                                ? 'No releases match your search.'
                                : 'No releases yet.'
                        }}
                    </p>
                    <p class="text-sm text-muted-foreground">
                        {{
                            filters.search
                                ? 'Try a different search term.'
                                : 'Sync releases to load versions from GitHub.'
                        }}
                    </p>
                </div>

                <div v-else class="overflow-x-auto">
                    <table class="w-full text-left text-sm">
                        <thead
                            class="border-b text-xs text-muted-foreground uppercase"
                        >
                            <tr>
                                <th class="py-3 pr-4 font-medium">Release</th>
                                <th class="py-3 pr-4 font-medium">Author</th>
                                <th class="py-3 pr-4 font-medium">Published</th>
                                <th class="py-3 pr-4 font-medium">Assets</th>
                                <th class="py-3 text-right font-medium">
                                    Link
                                </th>
                            </tr>
                        </thead>
                        <tbody>
                            <tr
                                v-for="release in releases.data"
                                :key="release.id"
                                class="border-b align-top last:border-b-0"
                            >
                                <td class="max-w-md py-3 pr-4">
                                    <div
                                        class="flex flex-wrap items-center gap-2"
                                    >
                                        <Badge variant="secondary">
                                            <Tag class="size-3" />
                                            {{ release.tag_name }}
                                        </Badge>
                                        <Badge
                                            v-if="release.is_prerelease"
                                            variant="outline"
                                        >
                                            Prerelease
                                        </Badge>
                                        <Badge
                                            v-if="release.is_draft"
                                            variant="outline"
                                        >
                                            Draft
                                        </Badge>
                                    </div>
                                    <p
                                        v-if="release.name"
                                        class="mt-1.5 font-medium"
                                    >
                                        {{ release.name }}
                                    </p>
                                    <p
                                        v-if="release.body"
                                        class="mt-1 line-clamp-3 text-xs whitespace-pre-line text-muted-foreground"
                                    >
                                        {{ release.body }}
                                    </p>
                                </td>
                                <td class="py-3 pr-4">
                                    <div
                                        v-if="release.author_login"
                                        class="flex items-center gap-2"
                                    >
                                        <img
                                            v-if="release.author_avatar_url"
                                            :src="release.author_avatar_url"
                                            :alt="release.author_login"
                                            class="size-6 rounded-full"
                                            loading="lazy"
                                        />
                                        <span class="text-muted-foreground">
                                            {{ release.author_login }}
                                        </span>
                                    </div>
                                    <span v-else class="text-muted-foreground">
                                        —
                                    </span>
                                </td>
                                <td
                                    class="py-3 pr-4 whitespace-nowrap text-muted-foreground"
                                >
                                    {{ formatDateTime(release.published_at) }}
                                </td>
                                <td class="py-3 pr-4 text-muted-foreground">
                                    {{ release.assets_count }}
                                </td>
                                <td class="py-3 text-right">
                                    <Button
                                        variant="ghost"
                                        size="icon"
                                        as-child
                                    >
                                        <a
                                            :href="release.url"
                                            target="_blank"
                                            rel="noopener noreferrer"
                                            :aria-label="`Open ${release.tag_name} on GitHub`"
                                        >
                                            <ExternalLink />
                                        </a>
                                    </Button>
                                </td>
                            </tr>
                        </tbody>
                    </table>
                </div>

                <div
                    v-if="releases.last_page > 1"
                    class="flex flex-wrap items-center justify-between gap-3 border-t pt-4"
                >
                    <p class="text-sm text-muted-foreground">
                        Showing {{ releases.from }}–{{ releases.to }} of
                        {{ releases.total }}
                    </p>

                    <nav
                        class="flex flex-wrap items-center gap-1"
                        aria-label="Pagination"
                    >
                        <template
                            v-for="(link, linkIndex) in releases.links"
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
