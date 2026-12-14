<script setup lang="ts">
import { useGenerationFailureCopy } from '@/composables/useGenerationFailureCopy';
import type { Generation } from '@/types';

const props = defineProps<{
    generation: Generation;
}>();

const failureCopy = useGenerationFailureCopy(() => props.generation);
</script>

<template>
    <div>
        <UAlert
            v-if="generation.failure?.type === 'ambiguous'"
            color="warning"
            variant="soft"
            icon="i-lucide-cloud-alert"
            :title="failureCopy?.title"
            :description="failureCopy?.description"
        />
        <UAlert
            v-else-if="generation.stalled"
            color="warning"
            variant="soft"
            icon="i-lucide-clock-alert"
            :title="$t('Taking longer than expected')"
            :description="
                $t(
                    'We don\'t have a final result yet. We\'ll keep checking automatically; check back later and don\'t create a duplicate request.',
                )
            "
        />
        <UAlert
            v-else-if="generation.status === 'queued'"
            color="info"
            variant="soft"
            icon="i-lucide-clock-3"
            :title="
                generation.job?.available_at
                    ? $t('Waiting to start')
                    : $t('Generation queued')
            "
            :description="
                generation.job?.available_at
                    ? $t(
                          'Your request is saved and will continue automatically when capacity is available.',
                      )
                    : $t(
                          'Your request is saved and will continue automatically. You can leave this page and return later.',
                      )
            "
        />
        <UAlert
            v-else-if="generation.status === 'processing'"
            color="info"
            variant="soft"
            icon="i-lucide-loader-circle"
            :title="$t('Generating your image')"
            :description="
                $t(
                    'Your request is underway. This page will update when your image is ready.',
                )
            "
        />
        <UAlert
            v-else-if="generation.status === 'failed'"
            color="error"
            variant="soft"
            icon="i-lucide-circle-x"
            :title="failureCopy?.title"
            :description="failureCopy?.description"
        />
    </div>
</template>
