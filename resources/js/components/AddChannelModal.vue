<script setup lang="ts">
import { useForm, useHttp } from '@inertiajs/vue3';
import { Plus, Search } from '@lucide/vue';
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
import { search as searchRoute } from '@/routes/youtube';
import { store } from '@/routes/youtube/channels';

type ChannelPreview = {
    youtube_id: string;
    title: string;
    description: string | null;
    thumbnail_url: string | null;
    url: string;
};

type SearchResponse = {
    channels?: ChannelPreview[];
};

const isOpen = defineModel<boolean>('isOpen');

const searchHttp = useHttp({ term: '' });
const addForm = useForm({ youtube_id: '' });

const previews = ref<ChannelPreview[]>([]);
const selectedYoutubeId = ref<string | null>(null);
const hasSearched = ref(false);
const searchError = ref<string | null>(null);

const resetState = () => {
    searchHttp.term = '';
    searchHttp.clearErrors();
    addForm.reset();
    addForm.clearErrors();
    previews.value = [];
    selectedYoutubeId.value = null;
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

const findChannels = async () => {
    searchError.value = null;
    previews.value = [];
    selectedYoutubeId.value = null;
    hasSearched.value = false;

    try {
        await searchHttp
            .transform((data) => ({ query: data.term }))
            .get(searchRoute.url(), {
                onSuccess: (response) => {
                    const data = response as SearchResponse | null;

                    previews.value = data?.channels ?? [];
                    selectedYoutubeId.value =
                        previews.value[0]?.youtube_id ?? null;
                    hasSearched.value = true;
                },
                onError: (errors) => {
                    searchError.value =
                        errors.query ?? 'Unable to search YouTube right now.';
                    hasSearched.value = true;
                },
                onHttpException: (response) => {
                    searchError.value =
                        parseErrorMessage(response.data) ??
                        'Unable to search YouTube right now.';
                    hasSearched.value = true;
                },
            });
    } catch {
        if (searchError.value === null) {
            searchError.value = 'Unable to search YouTube right now.';
            hasSearched.value = true;
        }
    }
};

const addSelectedChannel = () => {
    if (selectedYoutubeId.value === null) {
        return;
    }

    addForm.youtube_id = selectedYoutubeId.value;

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
                <DialogTitle>Add channel</DialogTitle>
                <DialogDescription>
                    Search YouTube by channel name, URL, or handle, then pick
                    the channel you want to add.
                </DialogDescription>
            </DialogHeader>

            <form class="space-y-2" @submit.prevent="findChannels">
                <Label for="channel-search">Channel</Label>
                <div class="flex gap-2">
                    <Input
                        id="channel-search"
                        v-model="searchHttp.term"
                        placeholder="Name, URL, or @handle"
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
                        :key="preview.youtube_id"
                        type="button"
                        class="flex w-full items-start gap-3 rounded-lg border p-3 text-left transition-colors"
                        :class="
                            selectedYoutubeId === preview.youtube_id
                                ? 'border-primary bg-primary/5 ring-1 ring-primary'
                                : 'hover:bg-muted/50'
                        "
                        @click="selectedYoutubeId = preview.youtube_id"
                    >
                        <img
                            v-if="preview.thumbnail_url"
                            :src="preview.thumbnail_url"
                            :alt="preview.title"
                            class="size-12 shrink-0 rounded-full object-cover"
                            loading="lazy"
                        />
                        <span
                            v-else
                            class="flex size-12 shrink-0 items-center justify-center rounded-full bg-muted text-xs text-muted-foreground"
                        >
                            YT
                        </span>
                        <span class="min-w-0 flex-1">
                            <span class="block truncate font-medium">
                                {{ preview.title }}
                            </span>
                            <span
                                v-if="preview.description"
                                class="mt-0.5 line-clamp-2 block text-sm text-muted-foreground"
                            >
                                {{ preview.description }}
                            </span>
                        </span>
                    </button>
                </template>

                <p
                    v-else-if="hasSearched && !searchError"
                    class="py-6 text-center text-sm text-muted-foreground"
                >
                    No channels found. Try a different search.
                </p>
                <p
                    v-else-if="!hasSearched"
                    class="py-6 text-center text-sm text-muted-foreground"
                >
                    Search to see matching YouTube channels.
                </p>
            </div>

            <InputError :message="addForm.errors.youtube_id" />

            <DialogFooter>
                <Button variant="outline" type="button" @click="isOpen = false">
                    Cancel
                </Button>
                <Button
                    type="button"
                    :disabled="selectedYoutubeId === null || addForm.processing"
                    @click="addSelectedChannel"
                >
                    <Spinner v-if="addForm.processing" />
                    <Plus v-else />
                    Add
                </Button>
            </DialogFooter>
        </DialogContent>
    </Dialog>
</template>
