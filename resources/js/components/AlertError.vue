<script setup lang="ts">
import { computed } from 'vue';

const props = defineProps<{
    errors: string[];
    title?: string;
}>();

const uniqueErrors = computed<string[]>(() =>
    Array.from(new Set(props.errors)),
);
</script>

<template>
    <UAlert
        color="error"
        variant="soft"
        icon="i-lucide-circle-alert"
        :title="$t(title ?? 'Something went wrong.')"
    >
        <template #description>
            <ul class="list-inside list-disc text-sm">
                <li v-for="error in uniqueErrors" :key="error">
                    {{ error }}
                </li>
            </ul>
        </template>
    </UAlert>
</template>
