<script setup lang="ts">
import { computed } from 'vue';
import { displayDecimal } from '@/lib/format';
import type { GenerationDiagnostics } from '@/types';
import GenerationJobDiagnostics from '@/components/GenerationJobDiagnostics.vue';
import GenerationWebhookDiagnostics from '@/components/GenerationWebhookDiagnostics.vue';

const props = defineProps<{
    diagnostics: GenerationDiagnostics;
}>();

const submissionJobs = computed(() =>
    props.diagnostics.jobs.filter((job) => job.type === 'submission'),
);
</script>

<template>
    <UCard class="border-muted">
        <div class="space-y-6">
            <div>
                <h2 class="font-semibold text-highlighted">
                    {{ $t('Administrator diagnostics') }}
                </h2>
            </div>

            <dl class="grid gap-4 text-sm sm:grid-cols-2 xl:grid-cols-4">
                <div>
                    <dt class="font-medium text-highlighted">
                        {{ $t('Owner') }}
                    </dt>
                    <dd class="mt-1 text-muted">
                        {{ diagnostics.owner.name }}
                    </dd>
                    <dd class="text-muted">
                        {{ diagnostics.owner.email }}
                    </dd>
                </div>
                <div>
                    <dt class="font-medium text-highlighted">
                        {{ $t('Provider generation ID') }}
                    </dt>
                    <dd class="mt-1 font-mono break-all text-muted">
                        {{ diagnostics.provider_id ?? '—' }}
                    </dd>
                </div>
                <div>
                    <dt class="font-medium text-highlighted">
                        {{ $t('Provider error code') }}
                    </dt>
                    <dd class="mt-1 font-mono break-all text-muted">
                        {{ diagnostics.provider_error_code ?? '—' }}
                    </dd>
                </div>
                <div>
                    <dt class="font-medium text-highlighted">
                        {{ $t('Actual provider cost') }}
                    </dt>
                    <dd class="mt-1 font-mono text-muted tabular-nums">
                        {{
                            diagnostics.actual_provider_cost === null
                                ? '—'
                                : `$${displayDecimal(diagnostics.actual_provider_cost)}`
                        }}
                    </dd>
                </div>
            </dl>

            <GenerationJobDiagnostics :jobs="submissionJobs" />
            <GenerationWebhookDiagnostics
                :receipts="diagnostics.webhook_events"
                :unmatched-receipts="diagnostics.unmatched_webhook_events"
            />
        </div>
    </UCard>
</template>
