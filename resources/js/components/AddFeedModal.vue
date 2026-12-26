<script setup lang="ts">
import { useForm } from '@inertiajs/vue3';
import { Plus, Rss } from '@lucide/vue';
import { watch } from 'vue';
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
import { store } from '@/routes/feeds';

const isOpen = defineModel<boolean>('isOpen');

const feedUrlExample = 'https://blog.laravel.com/feed';

const feedForm = useForm({
    url: '',
});

const resetState = () => {
    feedForm.reset();
    feedForm.clearErrors();
};

watch(isOpen, (open) => {
    if (!open) {
        resetState();
    }
});

const addFeed = () => {
    feedForm.post(store.url(), {
        preserveScroll: true,
        onSuccess: () => {
            isOpen.value = false;
        },
    });
};
</script>

<template>
    <Dialog :open="isOpen" @update:open="isOpen = $event">
        <DialogContent class="sm:max-w-lg">
            <DialogHeader>
                <DialogTitle>Add feed</DialogTitle>
                <DialogDescription>
                    Enter a website or feed URL. We'll detect the RSS or Atom
                    feed and load its latest content for you.
                </DialogDescription>
            </DialogHeader>

            <form class="space-y-2" @submit.prevent="addFeed">
                <Label for="feed-url">Feed URL</Label>
                <div class="flex gap-2">
                    <div class="relative flex-1">
                        <Rss
                            class="pointer-events-none absolute top-1/2 left-3 size-4 -translate-y-1/2 text-muted-foreground"
                        />
                        <Input
                            id="feed-url"
                            v-model="feedForm.url"
                            type="url"
                            :placeholder="feedUrlExample"
                            class="pl-9"
                            autocomplete="off"
                            autofocus
                        />
                    </div>
                </div>
                <p class="text-xs text-muted-foreground">
                    You can also paste a website URL, for example
                    https://blog.laravel.com, and we'll look for its feed.
                </p>
                <InputError :message="feedForm.errors.url" />
            </form>

            <DialogFooter>
                <Button variant="outline" type="button" @click="isOpen = false">
                    Cancel
                </Button>
                <Button
                    type="button"
                    :disabled="
                        feedForm.processing || feedForm.url.trim() === ''
                    "
                    @click="addFeed"
                >
                    <Spinner v-if="feedForm.processing" />
                    <Plus v-else />
                    Add feed
                </Button>
            </DialogFooter>
        </DialogContent>
    </Dialog>
</template>
