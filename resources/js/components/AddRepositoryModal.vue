<script setup lang="ts">
import { useForm, useHttp } from '@inertiajs/vue3';
import { GitBranch, Plus, Search, Star } from '@lucide/vue';
import { ref, watch } from 'vue';
import InputError from '@/components/InputError.vue';
import { Button } from '@/components/ui/button';
import {
    Dialog,
    DialogContent,
    DialogDescription,
    DialogFooter,
    DialogHeader,
    DialogTitle,
} from '@/components/ui/dialog';
import { Input } from '@/components/ui/input';
import { Label } from '@/components/ui/label';
import { Spinner } from '@/components/ui/spinner';
import { formatCount } from '@/lib/github';
import { search as searchRoute, store } from '@/routes/repos';

type RepositoryPreview = {
    github_id: number;
    name: string;
    url: string;
    description: string | null;
    language: string | null;
    avatar_url: string | null;
    stars_count: number;
};

type SearchResponse = {
    repositories?: RepositoryPreview[];
};

const isOpen = defineModel<boolean>('isOpen');

const searchHttp = useHttp({ term: '' });
const addForm = useForm({ name: '' });

const previews = ref<RepositoryPreview[]>([]);
const selectedName = ref<string | null>(null);
const hasSearched = ref(false);
const searchError = ref<string | null>(null);

const resetState = () => {
    searchHttp.term = '';
    searchHttp.clearErrors();
    addForm.reset();
    addForm.clearErrors();
    previews.value = [];
    selectedName.value = null;
    hasSearched.value = false;
    searchError.value = null;
};

watch(isOpen, (open) => {
    if (!open) {
        resetState();
    }
});

const parseErrorMessage = (rawData: string): string | null => {
    try {
        const parsed = JSON.parse(rawData) as { message?: unknown };

        return typeof parsed.message === 'string' && parsed.message !== ''
            ? parsed.message
            : null;
    } catch {
        return null;
    }
};

const findRepositories = async () => {
    searchError.value = null;
    previews.value = [];
    selectedName.value = null;
    hasSearched.value = false;

    try {
        await searchHttp
            .transform((data) => ({ query: data.term }))
            .get(searchRoute.url(), {
                onSuccess: (response) => {
                    const data = response as SearchResponse | null;

                    previews.value = data?.repositories ?? [];
                    selectedName.value = previews.value[0]?.name ?? null;
                    hasSearched.value = true;
                },
                onError: (errors) => {
                    searchError.value =
                        errors.query ?? 'Unable to search GitHub right now.';
                    hasSearched.value = true;
                },
                onHttpException: (response) => {
                    searchError.value =
                        parseErrorMessage(response.data) ??
                        'Unable to search GitHub right now.';
                    hasSearched.value = true;
                },
            });
    } catch {
        if (searchError.value === null) {
            searchError.value = 'Unable to search GitHub right now.';
            hasSearched.value = true;
        }
    }
};

const addSelectedRepository = () => {
    if (selectedName.value === null) {
        return;
    }

    addForm.name = selectedName.value;

    addForm.post(store.url(), {
        preserveScroll: true,
        onSuccess: () => {
            isOpen.value = false;
        },
    });
};
</script>

<template>
    <Dialog :open="isOpen" @update:open="isOpen = $event">
        <DialogContent class="sm:max-w-xl">
            <DialogHeader>
                <DialogTitle>Add repository</DialogTitle>
                <DialogDescription>
                    Enter a GitHub repository URL or search by name, then pick
                    the repository you want to track.
                </DialogDescription>
            </DialogHeader>

            <form class="space-y-2" @submit.prevent="findRepositories">
                <Label for="repository-search">Repository</Label>
                <div class="flex gap-2">
                    <Input
                        id="repository-search"
                        v-model="searchHttp.term"
                        placeholder="owner/repo or GitHub URL"
                        autocomplete="off"
                    />
                    <Button
                        type="submit"
                        :disabled="
                            searchHttp.processing ||
                            searchHttp.term.trim() === ''
                        "
                    >
                        <Spinner v-if="searchHttp.processing" />
                        <Search v-else />
                        Find
                    </Button>
                </div>
                <p
                    v-if="searchError"
                    class="text-sm text-red-600 dark:text-red-500"
                >
                    {{ searchError }}
                </p>
            </form>

            <div class="max-h-80 space-y-2 overflow-y-auto pr-1">
                <template v-if="previews.length > 0">
                    <button
                        v-for="preview in previews"
                        :key="preview.name"
                        type="button"
                        class="flex w-full items-start gap-3 rounded-lg border p-3 text-left transition-colors"
                        :class="
                            selectedName === preview.name
                                ? 'border-primary bg-primary/5 ring-1 ring-primary'
                                : 'hover:bg-muted/50'
                        "
                        @click="selectedName = preview.name"
                    >
                        <img
                            v-if="preview.avatar_url"
                            :src="preview.avatar_url"
                            :alt="preview.name"
                            class="size-12 shrink-0 rounded-lg object-cover"
                            loading="lazy"
                        />
                        <span
                            v-else
                            class="flex size-12 shrink-0 items-center justify-center rounded-lg bg-muted text-muted-foreground"
                        >
                            <GitBranch class="size-5" />
                        </span>
                        <span class="min-w-0 flex-1">
                            <span class="block truncate font-medium">
                                {{ preview.name }}
                            </span>
                            <span
                                v-if="preview.description"
                                class="mt-0.5 line-clamp-2 block text-sm text-muted-foreground"
                            >
                                {{ preview.description }}
                            </span>
                            <span
                                class="mt-1 flex flex-wrap items-center gap-2 text-xs text-muted-foreground"
                            >
                                <span
                                    v-if="preview.language"
                                    class="rounded bg-muted px-1.5 py-0.5"
                                >
                                    {{ preview.language }}
                                </span>
                                <span class="flex items-center gap-1">
                                    <Star class="size-3" />
                                    {{ formatCount(preview.stars_count) }}
                                </span>
                            </span>
                        </span>
                    </button>
                </template>

                <p
                    v-else-if="hasSearched && !searchError"
                    class="py-6 text-center text-sm text-muted-foreground"
                >
                    No repositories found. Try a different search.
                </p>
                <p
                    v-else-if="!hasSearched"
                    class="py-6 text-center text-sm text-muted-foreground"
                >
                    Search to see matching GitHub repositories.
                </p>
            </div>

            <InputError :message="addForm.errors.name" />

            <DialogFooter>
                <Button variant="outline" type="button" @click="isOpen = false">
                    Cancel
                </Button>
                <Button
                    type="button"
                    :disabled="selectedName === null || addForm.processing"
                    @click="addSelectedRepository"
                >
                    <Spinner v-if="addForm.processing" />
                    <Plus v-else />
                    Add
                </Button>
            </DialogFooter>
        </DialogContent>
    </Dialog>
</template>
