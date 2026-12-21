<script setup lang="ts">
import { Head } from '@inertiajs/vue3';
import Heading from '@/components/Heading.vue';
import { Badge } from '@/components/ui/badge';
import { Card, CardContent } from '@/components/ui/card';
import { index } from '@/routes/users';
import type { Role } from '@/types';

defineOptions({
    layout: {
        breadcrumbs: [
            {
                title: 'Users',
                href: index(),
            },
        ],
    },
});

type ListedUser = {
    id: number;
    name: string;
    email: string;
    role: Role;
};

defineProps<{
    users: ListedUser[];
}>();

const roleLabels: Record<Role, string> = {
    admin: 'Admin',
    editor: 'Editor',
    user: 'User',
};
</script>

<template>
    <Head title="Users" />

    <div
        class="flex h-full flex-1 flex-col gap-4 overflow-x-auto rounded-xl p-4"
    >
        <Heading
            title="Users"
            description="A list of all registered users and their roles."
        />

        <Card>
            <CardContent>
                <div class="overflow-x-auto">
                    <table class="w-full text-left text-sm">
                        <thead
                            class="border-b text-xs text-muted-foreground uppercase"
                        >
                            <tr>
                                <th class="py-3 pr-4 font-medium">Name</th>
                                <th class="py-3 pr-4 font-medium">Email</th>
                                <th class="py-3 font-medium">Role</th>
                            </tr>
                        </thead>
                        <tbody>
                            <tr
                                v-for="user in users"
                                :key="user.id"
                                class="border-b last:border-b-0"
                            >
                                <td class="py-3 pr-4 font-medium">
                                    {{ user.name }}
                                </td>
                                <td class="py-3 pr-4 text-muted-foreground">
                                    {{ user.email }}
                                </td>
                                <td class="py-3">
                                    <Badge
                                        :variant="
                                            user.role === 'admin'
                                                ? 'default'
                                                : 'secondary'
                                        "
                                    >
                                        {{ roleLabels[user.role] }}
                                    </Badge>
                                </td>
                            </tr>
                            <tr v-if="users.length === 0">
                                <td
                                    colspan="3"
                                    class="py-8 text-center text-muted-foreground"
                                >
                                    No users found.
                                </td>
                            </tr>
                        </tbody>
                    </table>
                </div>
            </CardContent>
        </Card>
    </div>
</template>
