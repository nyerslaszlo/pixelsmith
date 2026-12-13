<script setup lang="ts">
import { computed } from 'vue';
import type { NavigationMenuItem } from '@nuxt/ui';
import { toUrl } from '@/lib/utils';
import type { NavItem } from '@/types';

const props = withDefaults(
    defineProps<{
        items: NavItem[];
        collapsed?: boolean;
    }>(),
    {
        collapsed: false,
    },
);

const navigationItems = computed<NavigationMenuItem[]>(() =>
    props.items.map((item) => ({
        label: item.title,
        to: toUrl(item.href),
        icon: item.icon,
        target: '_blank',
    })),
);
</script>

<template>
    <UNavigationMenu
        :items="navigationItems"
        :collapsed="collapsed"
        orientation="vertical"
        tooltip
        color="neutral"
    />
</template>
