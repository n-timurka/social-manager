<script setup lang="ts">
import { Head, Link, router } from '@inertiajs/vue3';
import {
    Archive,
    CircleDot,
    EllipsisVertical,
    FolderSync,
    GitBranch,
    GitFork,
    Plus,
    RefreshCw,
    Search,
    Star,
    Tag,
    Trash2,
} from '@lucide/vue';
import { ref } from 'vue';
import AddRepositoryModal from '@/components/AddRepositoryModal.vue';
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

type PaginationLink = {
    url: string | null;
    label: string;
    active: boolean;
};

type PaginatedRepositories = {
    data: Repository[];
    current_page: number;
    last_page: number;
    from: number | null;
    to: number | null;
    total: number;
    links: PaginationLink[];
};

const props = defineProps<{
    repositories: PaginatedRepositories;
    filters: {
        search: string;
    };
}>();

const search = ref(props.filters.search ?? '');
const showAddRepositoryModal = ref(false);
const removingRepositoryName = ref<string | null>(null);
const refreshingRepositoryDataName = ref<string | null>(null);
const refreshingReleasesName = ref<string | null>(null);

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

const removeRepository = (repository: Repository) => {
    if (removingRepositoryName.value !== null) {
        return;
    }

    removingRepositoryName.value = repository.name;

    router.delete(destroy.url(repository.name), {
        preserveScroll: true,
        onFinish: () => {
            removingRepositoryName.value = null;
        },
    });
};

const refreshRepositoryData = (repository: Repository) => {
    if (refreshingRepositoryDataName.value !== null) {
        return;
    }

    refreshingRepositoryDataName.value = repository.name;

    router.post(
        refreshData.url(repository.name),
        {},
        {
            preserveScroll: true,
            onFinish: () => {
                refreshingRepositoryDataName.value = null;
            },
        },
    );
};

const refreshRepositoryReleases = (repository: Repository) => {
    if (refreshingReleasesName.value !== null) {
        return;
    }

    refreshingReleasesName.value = repository.name;

    router.post(
        refreshReleases.url(repository.name),
        {},
        {
            preserveScroll: true,
            onFinish: () => {
                refreshingReleasesName.value = null;
            },
        },
    );
};

const paginationLabel = (label: string): string =>
    label.replaceAll('&laquo;', '«').replaceAll('&raquo;', '»');
</script>

<template>
    <Head title="Repositories" />

    <div
        class="flex h-full flex-1 flex-col gap-4 overflow-x-auto rounded-xl p-4"
    >
        <div class="flex flex-wrap items-start justify-between gap-4">
            <Heading
                title="GitHub Repositories"
                description="Track GitHub repositories and check their latest releases."
            />

            <Button @click="showAddRepositoryModal = true">
                <Plus />
                Add repository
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
                            placeholder="Search your repositories..."
                            class="pl-9"
                            aria-label="Search repositories"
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
                    v-if="repositories.data.length > 0"
                    class="grid gap-4 sm:grid-cols-2 xl:grid-cols-3"
                >
                    <div
                        v-for="repository in repositories.data"
                        :key="repository.id"
                        class="relative flex flex-col gap-3 rounded-lg border p-4"
                    >
                        <div class="flex items-start gap-3">
                            <Link
                                v-if="repository.avatar_url"
                                :href="show.url(repository.name)"
                                class="shrink-0"
                            >
                                <img
                                    :src="repository.avatar_url"
                                    :alt="repository.name"
                                    class="size-14 rounded-lg object-cover"
                                    loading="lazy"
                                />
                            </Link>
                            <div
                                v-else
                                class="flex size-14 shrink-0 items-center justify-center rounded-lg bg-muted"
                            >
                                <GitBranch
                                    class="size-6 text-muted-foreground"
                                />
                            </div>

                            <div class="min-w-0 flex-1">
                                <Link
                                    :href="show.url(repository.name)"
                                    class="line-clamp-1 font-medium hover:underline"
                                >
                                    {{ repository.name }}
                                </Link>
                                <a
                                    :href="repository.url"
                                    target="_blank"
                                    rel="noopener noreferrer"
                                    class="line-clamp-1 text-xs text-muted-foreground hover:underline"
                                >
                                    github.com/{{ repository.name }}
                                </a>
                                <p
                                    v-if="repository.description"
                                    class="mt-1 line-clamp-2 text-sm text-muted-foreground"
                                >
                                    {{ repository.description }}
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
                            <Badge
                                v-if="repository.language"
                                variant="secondary"
                            >
                                {{ repository.language }}
                            </Badge>
                            <Badge
                                v-if="repository.is_archived"
                                variant="outline"
                            >
                                <Archive class="size-3" />
                                Archived
                            </Badge>
                        </div>

                        <div
                            class="flex flex-wrap items-center gap-3 text-xs text-muted-foreground"
                        >
                            <span class="flex items-center gap-1">
                                <Star class="size-3" />
                                {{ formatCount(repository.stars_count) }}
                            </span>
                            <span class="flex items-center gap-1">
                                <GitFork class="size-3" />
                                {{ formatCount(repository.forks_count) }}
                            </span>
                            <span class="flex items-center gap-1">
                                <CircleDot class="size-3" />
                                {{ formatCount(repository.issues_count) }}
                            </span>
                            <span class="flex items-center gap-1">
                                <Tag class="size-3" />
                                {{ formatCount(repository.releases_count) }}
                                releases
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
                                            refreshingRepositoryDataName ===
                                            repository.name
                                        "
                                        @click="
                                            refreshRepositoryData(repository)
                                        "
                                    >
                                        <RefreshCw />
                                        Refresh Data
                                    </DropdownMenuItem>
                                    <DropdownMenuItem
                                        :disabled="
                                            refreshingReleasesName ===
                                            repository.name
                                        "
                                        @click="
                                            refreshRepositoryReleases(
                                                repository,
                                            )
                                        "
                                    >
                                        <FolderSync />
                                        Sync Releases
                                    </DropdownMenuItem>
                                </DropdownMenuGroup>
                                <DropdownMenuSeparator />
                                <DropdownMenuGroup>
                                    <DropdownMenuItem
                                        variant="destructive"
                                        :disabled="
                                            removingRepositoryName ===
                                            repository.name
                                        "
                                        @click="removeRepository(repository)"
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
                        <GitBranch class="size-6 text-muted-foreground" />
                    </div>
                    <p class="font-medium">
                        {{
                            filters.search
                                ? 'No repositories match your search.'
                                : 'No repositories yet.'
                        }}
                    </p>
                    <p class="text-sm text-muted-foreground">
                        {{
                            filters.search
                                ? 'Try a different search term.'
                                : 'Add a GitHub repository to start tracking its releases.'
                        }}
                    </p>
                </div>

                <div
                    v-if="repositories.last_page > 1"
                    class="flex flex-wrap items-center justify-between gap-3 border-t pt-4"
                >
                    <p class="text-sm text-muted-foreground">
                        Showing {{ repositories.from }}–{{ repositories.to }} of
                        {{ repositories.total }}
                    </p>

                    <nav
                        class="flex flex-wrap items-center gap-1"
                        aria-label="Pagination"
                    >
                        <template
                            v-for="(link, linkIndex) in repositories.links"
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

        <AddRepositoryModal v-model:is-open="showAddRepositoryModal" />
    </div>
</template>
