<script setup lang="ts">
import { displayDecimal, formatDate } from '@/lib/format';
import type { Generation } from '@/types';

defineProps<{
    generation: Generation;
}>();
</script>

<template>
    <UCard>
        <dl class="space-y-4 text-sm">
            <div>
                <dt class="font-medium text-highlighted">
                    {{ $t('Current queued state') }}
                </dt>
                <dd class="mt-1 text-muted">
                    <template v-if="generation.job">
                        {{
                            $t('Background job: :status', {
                                status: generation.job.status,
                            })
                        }}
                    </template>
                    <template v-else>{{
                        $t('Provider state: :status', {
                            status: generation.status,
                        })
                    }}</template>
                </dd>
                <dd v-if="generation.job?.progress" class="mt-1 text-muted">
                    {{ generation.job.progress }}
                </dd>
            </div>
            <div v-if="generation.actual_user_charge !== null">
                <dt class="font-medium text-highlighted">
                    {{ $t('Actual charge') }}
                </dt>
                <dd
                    class="mt-1 font-mono text-xl font-semibold text-highlighted tabular-nums"
                >
                    ${{ displayDecimal(generation.actual_user_charge) }}
                </dd>
            </div>
            <div>
                <dt class="font-medium text-highlighted">
                    {{ $t('Provider completed') }}
                </dt>
                <dd class="mt-1 text-muted">
                    {{ formatDate(generation.provider_completed_at) }}
                </dd>
            </div>
        </dl>
    </UCard>
</template>
