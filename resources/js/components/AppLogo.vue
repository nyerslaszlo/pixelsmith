<script setup lang="ts">
import { usePage } from '@inertiajs/vue3';
import AppLogoIcon from '@/components/AppLogoIcon.vue';

withDefaults(
    defineProps<{
        collapsed?: boolean;
    }>(),
    {
        collapsed: false,
    },
);

const name = usePage().props.name;
</script>

<template>
    <div class="flex min-w-0 items-center gap-2">
        <div
            class="flex size-8 shrink-0 items-center justify-center rounded-md bg-inverted text-inverted"
        >
            <AppLogoIcon class="size-5 fill-current" />
        </div>
        <span
            v-if="!collapsed"
            class="truncate text-sm font-semibold text-highlighted"
        >
            {{ name }}
        </span>
    </div>
</template>
