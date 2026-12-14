<script setup lang="ts">
import { computed } from 'vue';
import { trans } from 'laravel-vue-i18n';
import type { Generation } from '@/types';

const props = defineProps<{
    generation: Generation;
}>();

const message = computed(() => {
    const generation = props.generation;

    if (generation.failure?.type === 'ambiguous') {
        return trans(
            "We're still confirming the result. We'll keep checking automatically; please don't submit a duplicate request.",
        );
    }

    if (generation.stalled) {
        return trans(
            "This is taking longer than expected. We'll keep checking automatically and update this page when there's a result.",
        );
    }

    switch (generation.status) {
        case 'queued':
            if (generation.job?.status === 'running') {
                return trans('Your request is being submitted.');
            }

            if (generation.job?.available_at) {
                return trans(
                    'Your request is saved and will continue automatically when capacity is available.',
                );
            }

            return trans('Your request is saved and waiting to start.');
        case 'processing':
            return trans(
                "Your image is being generated. We'll update this page when it's ready.",
            );
        case 'succeeded':
            return trans('Your image is ready.');
        case 'failed':
            return trans(
                'This generation did not complete. No charge applies.',
            );
    }
});
</script>

<template>
    <p class="text-sm text-muted">{{ message }}</p>
</template>
