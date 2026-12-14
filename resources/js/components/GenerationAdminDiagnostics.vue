<script setup lang="ts">
import GenerationJobDiagnostics from '@/components/GenerationJobDiagnostics.vue';
import GenerationWebhookDiagnostics from '@/components/GenerationWebhookDiagnostics.vue';
import { displayDecimal } from '@/lib/format';
import type { GenerationDiagnostics } from '@/types';

defineProps<{
    diagnostics: GenerationDiagnostics;
}>();
</script>

<template>
    <UCard class="border-muted">
        <div class="space-y-6">
            <div>
                <h2 class="font-semibold text-highlighted">
                    {{ $t('Administrator diagnostics') }}
                </h2>
                <p class="mt-1 text-sm text-muted">
                    {{
                        $t(
                            'Sanitized provider and queue details. Raw provider messages, payloads, credentials and signatures are never included.',
                        )
                    }}
                </p>
            </div>

            <dl
                class="grid gap-4 text-sm sm:grid-cols-2 xl:grid-cols-5"
            >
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
                <div>
                    <dt class="font-medium text-highlighted">
                        {{ $t('Background jobs') }}
                    </dt>
                    <dd class="mt-1 text-muted">
                        {{ diagnostics.jobs.length }}
                    </dd>
                </div>
            </dl>

            <GenerationJobDiagnostics :jobs="diagnostics.jobs" />
            <GenerationWebhookDiagnostics
                :receipts="diagnostics.webhook_events"
                :unmatched-receipts="
                    diagnostics.unmatched_webhook_events
                "
            />
        </div>
    </UCard>
</template>
