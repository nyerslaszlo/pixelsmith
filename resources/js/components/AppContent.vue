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
        <UDashboardPanel v-if="variant === 'sidebar'">
            <template v-if="$slots.header" #header>
                <slot name="header" />
            </template>
            <template #body>
                <slot />
            </template>
        </UDashboardPanel>
        <main v-else class="mx-auto flex w-full max-w-7xl flex-1 flex-col">
            <slot />
        </main>
    </div>
</template>
