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
    })),
);
</script>

<template>
    <nav class="space-y-2" :aria-label="$t('Platform')">
        <p
            v-if="!collapsed"
            class="px-2 text-xs font-medium tracking-wide text-dimmed uppercase"
        >
            {{ $t('Platform') }}
        </p>
        <UNavigationMenu
            :items="navigationItems"
            :collapsed="collapsed"
            orientation="vertical"
            tooltip
            highlight
        />
    </nav>
</template>
