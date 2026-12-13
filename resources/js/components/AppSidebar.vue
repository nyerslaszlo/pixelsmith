<script setup lang="ts">
import { Link, usePage } from '@inertiajs/vue3';
import { computed } from 'vue';
import { trans } from 'laravel-vue-i18n';
import AppLogo from '@/components/AppLogo.vue';
import NavFooter from '@/components/NavFooter.vue';
import NavMain from '@/components/NavMain.vue';
import NavUser from '@/components/NavUser.vue';
import { dashboard } from '@/routes';
import { edit as editPricing } from '@/routes/admin/pricing';
import { create, index } from '@/routes/generations';
import type { NavItem } from '@/types';

const page = usePage();

const mainNavItems = computed<NavItem[]>(() => [
    {
        title: trans('Dashboard'),
        href: dashboard(),
        icon: 'i-lucide-layout-grid',
    },
    {
        title: trans('Generate'),
        href: create(),
        icon: 'i-lucide-sparkles',
    },
    {
        title: trans('History'),
        href: index(),
        icon: 'i-lucide-history',
    },
    ...(page.props.auth.user.role === 'admin'
        ? [
              {
                  title: trans('Pricing settings'),
                  href: editPricing(),
                  icon: 'i-lucide-badge-percent',
              },
          ]
        : []),
]);

const footerNavItems = computed<NavItem[]>(() => [
    {
        title: trans('Repository'),
        href: 'https://github.com/laravel/vue-starter-kit',
        icon: 'i-lucide-folder-git-2',
    },
    {
        title: trans('Documentation'),
        href: 'https://laravel.com/docs/starter-kits#vue',
        icon: 'i-lucide-book-open',
    },
]);
</script>

<template>
    <UDashboardSidebar
        collapsible
        :collapsed-size="5"
        :default-size="18"
        :max-size="24"
    >
        <template #header="{ collapsed }">
            <Link
                :href="dashboard()"
                class="flex rounded-md focus-visible:outline-2 focus-visible:outline-offset-4 focus-visible:outline-primary"
            >
                <AppLogo :collapsed="collapsed" />
            </Link>
        </template>

        <template #default="{ collapsed }">
            <NavMain :items="mainNavItems" :collapsed="collapsed" />
        </template>

        <template #footer="{ collapsed }">
            <div class="space-y-3">
                <NavFooter :items="footerNavItems" :collapsed="collapsed" />
                <NavUser :collapsed="collapsed" />
            </div>
        </template>
    </UDashboardSidebar>
</template>
