<script setup lang="ts">
import { computed } from 'vue';
import { trans } from 'laravel-vue-i18n';
import { useAppearance } from '@/composables/useAppearance';
import type { Appearance } from '@/types';

const { appearance, updateAppearance } = useAppearance();

const tabs = computed(() => [
    {
        value: 'light' as Appearance,
        icon: 'i-lucide-sun',
        label: trans('Light'),
    },
    {
        value: 'dark' as Appearance,
        icon: 'i-lucide-moon',
        label: trans('Dark'),
    },
    {
        value: 'system' as Appearance,
        icon: 'i-lucide-monitor',
        label: trans('System'),
    },
]);
</script>

<template>
    <div class="inline-flex max-w-full flex-wrap gap-1 rounded-lg bg-muted p-1">
        <UButton
            v-for="tab in tabs"
            :key="tab.value"
            :icon="tab.icon"
            :label="tab.label"
            :color="appearance === tab.value ? 'primary' : 'neutral'"
            :variant="appearance === tab.value ? 'solid' : 'ghost'"
            size="sm"
            :aria-pressed="appearance === tab.value"
            @click="updateAppearance(tab.value)"
        />
    </div>
</template>
