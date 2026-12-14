<script setup lang="ts">
import type { AppVariant } from '@/types';

withDefaults(
    defineProps<{
        variant?: AppVariant;
    }>(),
    {
        variant: 'sidebar',
    },
);
</script>

<template>
    <div class="contents">
        <div v-if="variant === 'header'" class="flex min-h-dvh w-full flex-col">
            <slot />
        </div>
        <UDashboardGroup v-else storage-key="sidebar">
            <slot />
        </UDashboardGroup>
    </div>
</template>
