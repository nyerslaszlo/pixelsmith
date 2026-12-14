<script setup lang="ts">
import {
    formatReportAmount,
    formatReportDate,
    formatReportNumber,
    reconciliationStatusColor,
    reconciliationStatusLabel,
    tokenDifference,
    tokenTotal,
} from '@/lib/financial-report';
import type { DailyRow } from '@/types/financial-report';

defineProps<{ daily: DailyRow[] }>();
</script>

<template>
    <div class="divide-y divide-muted border-y border-muted md:hidden">
        <article v-for="day in daily" :key="day.date" class="space-y-3 py-5">
            <div class="flex items-center justify-between gap-3">
                <h3 class="font-medium text-highlighted">
                    {{ formatReportDate(day.date) }}
                </h3>
                <UBadge
                    :color="
                        reconciliationStatusColor(day.reconciliation.status)
                    "
                    variant="subtle"
                    :label="
                        reconciliationStatusLabel(day.reconciliation.status)
                    "
                />
            </div>
            <dl class="grid grid-cols-2 gap-x-4 gap-y-3 text-sm">
                <div>
                    <dt class="text-xs text-muted">
                        {{ $t('Generations local / provider') }}
                    </dt>
                    <dd class="mt-1 tabular-nums">
                        {{ formatReportNumber(day.generation_count) }} /
                        {{
                            formatReportNumber(
                                day.provider?.generations ?? null,
                            )
                        }}
                    </dd>
                </div>
                <div>
                    <dt class="text-xs text-muted">
                        {{ $t('Tokens local / provider') }}
                    </dt>
                    <dd class="mt-1 tabular-nums">
                        {{ formatReportNumber(tokenTotal(day.tokens)) }} /
                        {{
                            formatReportNumber(
                                day.provider ? tokenTotal(day.provider) : null,
                            )
                        }}
                    </dd>
                </div>
                <div>
                    <dt class="text-xs text-muted">{{ $t('Credit Spend') }}</dt>
                    <dd class="mt-1 tabular-nums">
                        {{ formatReportAmount(day.credit_spend) }}
                    </dd>
                </div>
                <div>
                    <dt class="text-xs text-muted">{{ $t('Profit') }}</dt>
                    <dd
                        class="mt-1 tabular-nums"
                        :class="day.profit.startsWith('-') ? 'text-error' : ''"
                    >
                        {{ formatReportAmount(day.profit) }}
                    </dd>
                </div>
                <div>
                    <dt class="text-xs text-muted">
                        {{ $t('Provider Cost') }}
                    </dt>
                    <dd class="mt-1 tabular-nums">
                        {{ formatReportAmount(day.provider_cost) }}
                    </dd>
                </div>
                <div>
                    <dt class="text-xs text-muted">
                        {{ $t('Pixelforge cost_usd') }}
                    </dt>
                    <dd class="mt-1 tabular-nums">
                        {{ formatReportAmount(day.provider?.cost_usd ?? null) }}
                    </dd>
                </div>
                <div>
                    <dt class="text-xs text-muted">
                        {{ $t('Cost difference') }}
                    </dt>
                    <dd class="mt-1 tabular-nums">
                        {{
                            formatReportAmount(
                                day.reconciliation.provider_cost_difference,
                            )
                        }}
                    </dd>
                </div>
                <div>
                    <dt class="text-xs text-muted">
                        {{ $t('Token difference') }}
                    </dt>
                    <dd class="mt-1 tabular-nums">
                        {{ formatReportNumber(tokenDifference(day)) }}
                    </dd>
                </div>
            </dl>
            <p v-if="day.discrepancy_count" class="text-xs text-warning">
                {{
                    $t(':count record discrepancies', {
                        count: formatReportNumber(day.discrepancy_count),
                    })
                }}
            </p>
        </article>
    </div>
</template>
