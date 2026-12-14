<script setup lang="ts">
import GenerationStateSummary from '@/components/GenerationStateSummary.vue';
import { displayDecimal, formatDate } from '@/lib/format';
import type { Generation } from '@/types';

defineProps<{
    generation: Generation;
}>();
</script>

<template>
    <div class="grid gap-1 text-left lg:text-right">
        <div v-if="generation.actual_user_charge !== null">
            <p class="text-xs font-medium text-muted">
                {{ $t('Actual charge') }}
            </p>
            <p
                class="mt-1 text-2xl font-semibold tracking-tight text-highlighted tabular-nums"
            >
                ${{ displayDecimal(generation.actual_user_charge) }}
            </p>
        </div>
        <div v-else-if="generation.reservation?.state === 'active'">
            <p class="text-xs font-medium text-muted">
                {{ $t('Reserved maximum') }}
            </p>
            <p
                class="mt-1 text-2xl font-semibold tracking-tight text-highlighted tabular-nums"
            >
                ${{ displayDecimal(generation.reservation.maximum_amount) }}
            </p>
            <p class="mt-1 max-w-xs text-xs leading-5 text-muted">
                {{
                    $t(
                        'Held until the final result; unused credits are released.',
                    )
                }}
            </p>
        </div>
        <div v-else class="max-w-xs">
            <GenerationStateSummary :generation="generation" />
        </div>
        <p
            v-if="generation.completed_at ?? generation.provider_completed_at"
            class="text-xs leading-4 text-muted"
        >
            {{ $t('Completed') }}
            <time
                :datetime="
                    generation.completed_at ??
                    generation.provider_completed_at ??
                    undefined
                "
            >
                {{
                    formatDate(
                        generation.completed_at ??
                            generation.provider_completed_at,
                    )
                }}
            </time>
        </p>
    </div>
</template>
