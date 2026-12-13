<script setup lang="ts">
import { Link, usePage } from '@inertiajs/vue3';
import { computed } from 'vue';
import AppLogo from '@/components/AppLogo.vue';
import NavFooter from '@/components/NavFooter.vue';
import NavMain from '@/components/NavMain.vue';
import NavUser from '@/components/NavUser.vue';
import { dashboard } from '@/routes';
import { externalNavigation, mainNavigation } from '@/lib/navigation';
import type { NavItem } from '@/types';

const page = usePage();

const mainNavItems = computed<NavItem[]>(() =>
    mainNavigation(page.props.auth.user.role === 'admin').map((item) => ({
        title: item.label,
        href: item.to,
        icon: item.icon,
    })),
);

const footerNavItems = computed<NavItem[]>(() =>
    externalNavigation().map((item) => ({
        title: item.label,
        href: item.to,
        icon: item.icon,
    })),
);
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
