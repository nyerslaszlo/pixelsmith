<script setup lang="ts">
withDefaults(
    defineProps<{
        title: string;
        description?: string;
        variant?: 'default' | 'small';
    }>(),
    {
        variant: 'default',
    },
);
</script>

<template>
    <header :class="variant === 'small' ? 'space-y-1' : 'space-y-1.5'">
        <h2
            :class="
                variant === 'small'
                    ? 'text-base font-medium text-highlighted'
                    : 'text-2xl font-semibold tracking-tight text-highlighted'
            "
        >
            {{ $t(title) }}
        </h2>
        <p v-if="description" class="max-w-prose text-sm text-muted">
            {{ $t(description) }}
        </p>
    </header>
</template>
