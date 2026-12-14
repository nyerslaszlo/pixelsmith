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
    <!-- impeccable-variants-start db48ba0c -->
    <div
        data-impeccable-variants="db48ba0c"
        data-impeccable-variant-count="3"
        style="display: contents"
    >
        <!-- Original -->
        <div data-impeccable-variant="original">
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
        </div>
        <!-- Variants: insert below this line -->
        <div data-impeccable-variant="1">
            <section
                class="border-t border-muted pt-8"
                aria-labelledby="diagnostics-plain-heading"
            >
                <div class="max-w-prose">
                    <h2
                        id="diagnostics-plain-heading"
                        class="text-sm font-semibold text-highlighted"
                    >
                        {{ $t('Administrator diagnostics') }}
                    </h2>
                    <p class="mt-2 text-sm leading-6 text-muted">
                        {{
                            $t(
                                'Sanitized provider and queue details. Raw provider messages, payloads, credentials and signatures are never included.',
                            )
                        }}
                    </p>
                </div>
                <dl
                    class="mt-6 grid gap-x-8 gap-y-5 text-sm sm:grid-cols-2 xl:grid-cols-5"
                >
                    <div>
                        <dt class="text-xs text-muted">{{ $t('Owner') }}</dt>
                        <dd class="mt-1.5 font-medium text-highlighted">
                            {{ diagnostics.owner.name }}
                        </dd>
                        <dd class="mt-0.5 text-xs break-all text-muted">
                            {{ diagnostics.owner.email }}
                        </dd>
                    </div>
                    <div>
                        <dt class="text-xs text-muted">
                            {{ $t('Provider generation ID') }}
                        </dt>
                        <dd class="mt-1.5 font-mono break-all text-highlighted">
                            {{ diagnostics.provider_id ?? '—' }}
                        </dd>
                    </div>
                    <div>
                        <dt class="text-xs text-muted">
                            {{ $t('Provider error code') }}
                        </dt>
                        <dd class="mt-1.5 font-mono break-all text-highlighted">
                            {{ diagnostics.provider_error_code ?? '—' }}
                        </dd>
                    </div>
                    <div>
                        <dt class="text-xs text-muted">
                            {{ $t('Actual provider cost') }}
                        </dt>
                        <dd
                            class="mt-1.5 font-mono text-highlighted tabular-nums"
                        >
                            {{
                                diagnostics.actual_provider_cost === null
                                    ? '—'
                                    : `$${displayDecimal(diagnostics.actual_provider_cost)}`
                            }}
                        </dd>
                    </div>
                    <div>
                        <dt class="text-xs text-muted">
                            {{ $t('Background jobs') }}
                        </dt>
                        <dd class="mt-1.5 text-highlighted">
                            {{ diagnostics.jobs.length }}
                        </dd>
                    </div>
                </dl>
                <div class="mt-8 space-y-6">
                    <GenerationJobDiagnostics
                        :jobs="diagnostics.jobs"
                    /><GenerationWebhookDiagnostics
                        :receipts="diagnostics.webhook_events"
                        :unmatched-receipts="
                            diagnostics.unmatched_webhook_events
                        "
                    />
                </div>
            </section>
        </div>
        <div data-impeccable-variant="2" style="display: none">
            <section
                class="border-y border-muted"
                aria-labelledby="diagnostics-divided-heading"
            >
                <div
                    class="flex flex-col gap-2 py-5 sm:flex-row sm:items-center sm:justify-between"
                >
                    <div>
                        <h2
                            id="diagnostics-divided-heading"
                            class="text-sm font-semibold text-highlighted"
                        >
                            {{ $t('Administrator diagnostics') }}
                        </h2>
                        <p class="mt-1 text-xs text-muted">
                            {{ $t('Sanitized provider and queue details.') }}
                        </p>
                    </div>
                    <UBadge
                        color="neutral"
                        variant="subtle"
                        icon="i-lucide-shield-check"
                        :label="$t('Sensitive data excluded')"
                    />
                </div>
                <dl
                    class="grid grid-cols-2 gap-x-6 gap-y-5 border-t border-muted py-5 text-sm lg:grid-cols-4"
                >
                    <div>
                        <dt class="text-xs text-muted">{{ $t('Owner') }}</dt>
                        <dd class="mt-1 font-medium text-highlighted">
                            {{ diagnostics.owner.name }}
                        </dd>
                        <dd class="text-xs break-all text-muted">
                            {{ diagnostics.owner.email }}
                        </dd>
                    </div>
                    <div>
                        <dt class="text-xs text-muted">
                            {{ $t('Provider generation ID') }}
                        </dt>
                        <dd class="mt-1 font-mono break-all text-highlighted">
                            {{ diagnostics.provider_id ?? '—' }}
                        </dd>
                    </div>
                    <div>
                        <dt class="text-xs text-muted">
                            {{ $t('Provider error code') }}
                        </dt>
                        <dd class="mt-1 font-mono break-all text-highlighted">
                            {{ diagnostics.provider_error_code ?? '—' }}
                        </dd>
                    </div>
                    <div>
                        <dt class="text-xs text-muted">
                            {{ $t('Actual provider cost') }}
                        </dt>
                        <dd
                            class="mt-1 font-mono text-highlighted tabular-nums"
                        >
                            {{
                                diagnostics.actual_provider_cost === null
                                    ? '—'
                                    : `$${displayDecimal(diagnostics.actual_provider_cost)}`
                            }}
                        </dd>
                    </div>
                </dl>
                <div class="space-y-6 border-t border-muted py-6">
                    <GenerationJobDiagnostics
                        :jobs="diagnostics.jobs"
                    /><GenerationWebhookDiagnostics
                        :receipts="diagnostics.webhook_events"
                        :unmatched-receipts="
                            diagnostics.unmatched_webhook_events
                        "
                    />
                </div>
            </section>
        </div>
        <div data-impeccable-variant="3" style="display: none">
            <section
                class="rounded-xl border border-muted bg-elevated/20"
                aria-labelledby="diagnostics-operations-heading"
            >
                <div class="p-5 sm:p-6">
                    <div class="max-w-prose">
                        <h2
                            id="diagnostics-operations-heading"
                            class="text-sm font-semibold text-highlighted"
                        >
                            {{ $t('Administrator diagnostics') }}
                        </h2>
                        <p class="mt-2 text-sm leading-6 text-muted">
                            {{
                                $t(
                                    'Sanitized provider and queue details. Raw provider messages, payloads, credentials and signatures are never included.',
                                )
                            }}
                        </p>
                    </div>
                    <dl
                        class="mt-6 grid gap-x-6 gap-y-5 text-sm sm:grid-cols-2 xl:grid-cols-5"
                    >
                        <div>
                            <dt class="text-xs text-muted">
                                {{ $t('Owner') }}
                            </dt>
                            <dd class="mt-1.5 font-medium text-highlighted">
                                {{ diagnostics.owner.name }}
                            </dd>
                            <dd class="mt-0.5 text-xs break-all text-muted">
                                {{ diagnostics.owner.email }}
                            </dd>
                        </div>
                        <div>
                            <dt class="text-xs text-muted">
                                {{ $t('Provider generation ID') }}
                            </dt>
                            <dd
                                class="mt-1.5 font-mono break-all text-highlighted"
                            >
                                {{ diagnostics.provider_id ?? '—' }}
                            </dd>
                        </div>
                        <div>
                            <dt class="text-xs text-muted">
                                {{ $t('Provider error code') }}
                            </dt>
                            <dd
                                class="mt-1.5 font-mono break-all text-highlighted"
                            >
                                {{ diagnostics.provider_error_code ?? '—' }}
                            </dd>
                        </div>
                        <div>
                            <dt class="text-xs text-muted">
                                {{ $t('Actual provider cost') }}
                            </dt>
                            <dd
                                class="mt-1.5 font-mono text-highlighted tabular-nums"
                            >
                                {{
                                    diagnostics.actual_provider_cost === null
                                        ? '—'
                                        : `$${displayDecimal(diagnostics.actual_provider_cost)}`
                                }}
                            </dd>
                        </div>
                        <div>
                            <dt class="text-xs text-muted">
                                {{ $t('Background jobs') }}
                            </dt>
                            <dd class="mt-1.5 text-highlighted">
                                {{ diagnostics.jobs.length }}
                            </dd>
                        </div>
                    </dl>
                </div>
                <div class="space-y-6 border-t border-muted p-5 sm:p-6">
                    <GenerationJobDiagnostics
                        :jobs="diagnostics.jobs"
                    /><GenerationWebhookDiagnostics
                        :receipts="diagnostics.webhook_events"
                        :unmatched-receipts="
                            diagnostics.unmatched_webhook_events
                        "
                    />
                </div>
            </section>
        </div>
    </div>
    <!-- impeccable-variants-end db48ba0c -->
</template>
