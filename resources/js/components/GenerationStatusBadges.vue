<script setup lang="ts">
import type { GenerationStatus } from '@/types';

defineProps<{
    status: GenerationStatus;
    stalled: boolean;
}>();

const statusColor = (
    status: GenerationStatus,
): 'success' | 'error' | 'info' | 'warning' => {
    if (status === 'succeeded') return 'success';
    if (status === 'failed') return 'error';
    if (status === 'processing') return 'info';

    return 'warning';
};
</script>

<template>
    <div class="flex flex-wrap items-center gap-2">
        <UBadge
            :color="statusColor(status)"
            variant="subtle"
            :label="$t(status.charAt(0).toUpperCase() + status.slice(1))"
        />
        <UBadge
            v-if="stalled"
            color="warning"
            variant="soft"
            :label="$t('Taking longer than expected')"
        />
    </div>
</template>
