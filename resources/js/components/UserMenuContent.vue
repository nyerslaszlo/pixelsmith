<script setup lang="ts">
import { computed } from 'vue';
import { router } from '@inertiajs/vue3';
import type { DropdownMenuItem } from '@nuxt/ui';
import { trans } from 'laravel-vue-i18n';
import { logout } from '@/routes';
import { edit } from '@/routes/profile';
import type { User } from '@/types';
import UserInfo from '@/components/UserInfo.vue';

defineProps<{
    user: User;
    content?: Record<string, unknown>;
}>();

const handleLogout = (): void => {
    router.flushAll();
    router.post(logout().url);
};

const items = computed<DropdownMenuItem[][]>(() => [
    [
        {
            label: trans('Settings'),
            icon: 'i-lucide-settings',
            to: edit().url,
        },
    ],
    [
        {
            label: trans('Log out'),
            icon: 'i-lucide-log-out',
            'data-test': 'logout-button',
            onSelect: handleLogout,
        },
    ],
]);
</script>

<template>
    <UDropdownMenu
        :items="items"
        :content="{ align: 'end', ...content }"
        :ui="{ content: 'w-56' }"
    >
        <slot />

        <template #content-top>
            <div class="flex items-center gap-2 p-2">
                <UserInfo :user="user" show-email />
            </div>
            <USeparator class="mb-1" />
        </template>
    </UDropdownMenu>
</template>
