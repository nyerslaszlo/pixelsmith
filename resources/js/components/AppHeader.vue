<script setup lang="ts">
import { computed } from 'vue';
import { Link, usePage } from '@inertiajs/vue3';
import { dashboard } from '@/routes';
import type { BreadcrumbItem } from '@/types';
import AdminTopbarNav from '@/components/AdminTopbarNav.vue';
import AppLogo from '@/components/AppLogo.vue';
import Breadcrumbs from '@/components/Breadcrumbs.vue';
import UserMenuContent from '@/components/UserMenuContent.vue';

withDefaults(
    defineProps<{
        breadcrumbs?: BreadcrumbItem[];
    }>(),
    {
        breadcrumbs: () => [],
    },
);

const page = usePage();
const auth = computed(() => page.props.auth);
</script>

<template>
    <div>
        <UHeader :ui="{ root: 'h-16', container: 'max-w-7xl px-4' }">
            <template #title>
                <Link :href="dashboard()" class="rounded-md">
                    <AppLogo />
                </Link>
            </template>

            <template #right>
                <AdminTopbarNav />

                <UserMenuContent :user="auth.user">
                    <UButton
                        color="neutral"
                        variant="ghost"
                        :aria-label="$t('Open the user menu')"
                        class="rounded-full p-1"
                    >
                        <UAvatar
                            :src="auth.user.avatar || undefined"
                            :alt="auth.user.name"
                            size="sm"
                        />
                    </UButton>
                </UserMenuContent>
            </template>
        </UHeader>

        <div
            v-if="breadcrumbs.length > 1"
            class="border-b border-muted bg-default"
        >
            <div class="mx-auto flex h-12 max-w-7xl items-center px-4">
                <Breadcrumbs :breadcrumbs="breadcrumbs" />
            </div>
        </div>
    </div>
</template>
