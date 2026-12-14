<script setup lang="ts">
import {
    formatReportAmount,
    formatReportNumber,
    tokenTotal,
} from '@/lib/financial-report';
import type { LocalRange, ProviderTotals } from '@/types/financial-report';

defineProps<{
    local: LocalRange;
    providerTotal: ProviderTotals | null;
    providerDailyTotal: ProviderTotals | null;
}>();
</script>

<template>
    <div
        class="grid border-y border-muted md:grid-cols-3 md:divide-x md:divide-muted"
    >
        <div class="py-4 md:pr-5">
            <h3 class="text-sm font-medium text-highlighted">
                {{ $t('Pixelsmith, all users') }}
            </h3>
            <dl class="mt-3 space-y-2 text-sm">
                <div class="flex justify-between gap-4">
                    <dt class="text-muted">{{ $t('Generations') }}</dt>
                    <dd class="tabular-nums">
                        {{ formatReportNumber(local.generation_count) }}
                    </dd>
                </div>
                <div class="flex justify-between gap-4">
                    <dt class="text-muted">{{ $t('Provider Cost') }}</dt>
                    <dd class="tabular-nums">
                        {{ formatReportAmount(local.provider_cost) }}
                    </dd>
                </div>
                <div class="flex justify-between gap-4">
                    <dt class="text-muted">{{ $t('Total tokens') }}</dt>
                    <dd class="tabular-nums">
                        {{ formatReportNumber(tokenTotal(local.tokens)) }}
                    </dd>
                </div>
            </dl>
        </div>
        <div class="border-t border-muted py-4 md:border-t-0 md:px-5">
            <h3 class="text-sm font-medium text-highlighted">
                {{ $t('Pixelforge total') }}
            </h3>
            <dl v-if="providerTotal" class="mt-3 space-y-2 text-sm">
                <div class="flex justify-between gap-4">
                    <dt class="text-muted">{{ $t('Generations') }}</dt>
                    <dd class="tabular-nums">
                        {{ formatReportNumber(providerTotal.generations) }}
                    </dd>
                </div>
                <div class="flex justify-between gap-4">
                    <dt class="text-muted">{{ $t('Provider Cost') }}</dt>
                    <dd class="tabular-nums">
                        {{ formatReportAmount(providerTotal.cost_usd) }}
                    </dd>
                </div>
                <div class="flex justify-between gap-4">
                    <dt class="text-muted">{{ $t('Total tokens') }}</dt>
                    <dd class="tabular-nums">
                        {{ formatReportNumber(tokenTotal(providerTotal)) }}
                    </dd>
                </div>
            </dl>
            <p v-else class="mt-3 text-sm text-muted">
                {{ $t('Provider figures are unavailable.') }}
            </p>
        </div>
        <div class="border-t border-muted py-4 md:border-t-0 md:pl-5">
            <h3 class="text-sm font-medium text-highlighted">
                {{ $t('Sum of Pixelforge daily rows') }}
            </h3>
            <dl v-if="providerDailyTotal" class="mt-3 space-y-2 text-sm">
                <div class="flex justify-between gap-4">
                    <dt class="text-muted">{{ $t('Generations') }}</dt>
                    <dd class="tabular-nums">
                        {{ formatReportNumber(providerDailyTotal.generations) }}
                    </dd>
                </div>
                <div class="flex justify-between gap-4">
                    <dt class="text-muted">{{ $t('Provider Cost') }}</dt>
                    <dd class="tabular-nums">
                        {{ formatReportAmount(providerDailyTotal.cost_usd) }}
                    </dd>
                </div>
                <div class="flex justify-between gap-4">
                    <dt class="text-muted">{{ $t('Total tokens') }}</dt>
                    <dd class="tabular-nums">
                        {{ formatReportNumber(tokenTotal(providerDailyTotal)) }}
                    </dd>
                </div>
            </dl>
            <p v-else class="mt-3 text-sm text-muted">
                {{ $t('Provider figures are unavailable.') }}
            </p>
        </div>
    </div>
</template>
