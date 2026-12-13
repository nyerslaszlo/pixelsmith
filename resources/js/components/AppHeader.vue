<script setup lang="ts">
import { Link, usePage } from '@inertiajs/vue3';
import { computed } from 'vue';
import type { NavigationMenuItem } from '@nuxt/ui';
import { trans } from 'laravel-vue-i18n';
import AppLogo from '@/components/AppLogo.vue';
import Breadcrumbs from '@/components/Breadcrumbs.vue';
import UserMenuContent from '@/components/UserMenuContent.vue';
import { dashboard } from '@/routes';
import { edit as editPricing } from '@/routes/admin/pricing';
import { create } from '@/routes/generations';
import type { BreadcrumbItem } from '@/types';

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

const mainNavItems = computed<NavigationMenuItem[]>(() => [
    {
        label: trans('Dashboard'),
        to: dashboard().url,
        icon: 'i-lucide-layout-grid',
    },
    {
        label: trans('Generate'),
        to: create().url,
        icon: 'i-lucide-sparkles',
    },
    ...(auth.value.user.role === 'admin'
        ? [
              {
                  label: trans('Pricing settings'),
                  to: editPricing().url,
                  icon: 'i-lucide-badge-percent',
              },
          ]
        : []),
]);

const rightNavItems = computed<NavigationMenuItem[]>(() => [
    {
        label: trans('Repository'),
        to: 'https://github.com/laravel/vue-starter-kit',
        target: '_blank',
        icon: 'i-lucide-folder-git-2',
    },
    {
        label: trans('Documentation'),
        to: 'https://laravel.com/docs/starter-kits#vue',
        target: '_blank',
        icon: 'i-lucide-book-open',
    },
]);

const mobileNavItems = computed<NavigationMenuItem[][]>(() => [
    mainNavItems.value,
    rightNavItems.value,
]);
</script>

<template>
    <div>
        <UHeader :ui="{ root: 'h-16', container: 'max-w-7xl px-4' }">
            <template #title>
                <Link :href="dashboard()" class="rounded-md">
                    <AppLogo />
                </Link>
            </template>

            <UNavigationMenu :items="mainNavItems" highlight />

            <template #right>
                <div class="hidden items-center gap-1 lg:flex">
                    <UTooltip
                        v-for="item in rightNavItems"
                        :key="item.label"
                        :text="item.label"
                    >
                        <UButton
                            :to="item.to"
                            :target="item.target"
                            :icon="item.icon"
                            :aria-label="item.label"
                            color="neutral"
                            variant="ghost"
                        />
                    </UTooltip>
                </div>

                <UserMenuContent :user="auth.user">
                    <UButton
                        color="neutral"
                        variant="ghost"
                        class="rounded-full p-1"
                        :aria-label="$t('Open the user menu')"
                    >
                        <UAvatar
                            :src="auth.user.avatar || undefined"
                            :alt="auth.user.name"
                            size="sm"
                        />
                    </UButton>
                </UserMenuContent>
            </template>

            <template #body>
                <UNavigationMenu
                    :items="mobileNavItems"
                    orientation="vertical"
                    class="-mx-2.5"
                />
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
