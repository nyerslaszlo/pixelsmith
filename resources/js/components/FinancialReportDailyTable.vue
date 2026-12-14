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
    <div class="hidden overflow-x-auto md:block">
        <table class="w-full min-w-6xl text-sm">
            <thead class="border-b border-muted text-left text-xs text-muted">
                <tr>
                    <th scope="col" class="py-2 pr-4 font-medium">
                        {{ $t('UTC day') }}
                    </th>
                    <th scope="col" class="py-2 pr-4 text-right font-medium">
                        {{ $t('Generations') }}
                    </th>
                    <th scope="col" class="py-2 pr-4 text-right font-medium">
                        {{ $t('Credit Spend') }}
                    </th>
                    <th scope="col" class="py-2 pr-4 text-right font-medium">
                        {{ $t('Provider Cost') }}
                    </th>
                    <th scope="col" class="py-2 pr-4 text-right font-medium">
                        {{ $t('Profit') }}
                    </th>
                    <th scope="col" class="py-2 pr-4 text-right font-medium">
                        {{ $t('Pixelforge cost_usd') }}
                    </th>
                    <th scope="col" class="py-2 pr-4 text-right font-medium">
                        {{ $t('Cost difference') }}
                    </th>
                    <th scope="col" class="py-2 pr-4 text-right font-medium">
                        {{ $t('Tokens local / provider') }}
                    </th>
                    <th scope="col" class="py-2 text-right font-medium">
                        {{ $t('State') }}
                    </th>
                </tr>
            </thead>
            <tbody class="divide-y divide-muted">
                <tr v-for="day in daily" :key="day.date">
                    <th
                        scope="row"
                        class="py-3 pr-4 text-left font-medium whitespace-nowrap"
                    >
                        {{ formatReportDate(day.date) }}
                        <span
                            v-if="day.discrepancy_count"
                            class="block text-xs font-normal text-warning"
                        >
                            {{
                                $t(':count discrepancies', {
                                    count: formatReportNumber(
                                        day.discrepancy_count,
                                    ),
                                })
                            }}
                        </span>
                    </th>
                    <td class="py-3 pr-4 text-right tabular-nums">
                        {{ formatReportNumber(day.generation_count) }}
                        <span
                            v-if="day.provider"
                            class="block text-xs text-muted"
                        >
                            / {{ formatReportNumber(day.provider.generations) }}
                        </span>
                    </td>
                    <td class="py-3 pr-4 text-right tabular-nums">
                        {{ formatReportAmount(day.credit_spend) }}
                    </td>
                    <td class="py-3 pr-4 text-right tabular-nums">
                        {{ formatReportAmount(day.provider_cost) }}
                    </td>
                    <td
                        class="py-3 pr-4 text-right tabular-nums"
                        :class="day.profit.startsWith('-') ? 'text-error' : ''"
                    >
                        {{ formatReportAmount(day.profit) }}
                    </td>
                    <td class="py-3 pr-4 text-right tabular-nums">
                        {{ formatReportAmount(day.provider?.cost_usd ?? null) }}
                    </td>
                    <td class="py-3 pr-4 text-right tabular-nums">
                        {{
                            formatReportAmount(
                                day.reconciliation.provider_cost_difference,
                            )
                        }}
                    </td>
                    <td class="py-3 pr-4 text-right tabular-nums">
                        {{ formatReportNumber(tokenTotal(day.tokens)) }} /
                        {{
                            formatReportNumber(
                                day.provider ? tokenTotal(day.provider) : null,
                            )
                        }}
                        <span
                            v-if="tokenDifference(day) !== null"
                            class="block text-xs text-muted"
                        >
                            {{
                                $t('Difference: :count', {
                                    count: formatReportNumber(
                                        tokenDifference(day),
                                    ),
                                })
                            }}
                        </span>
                    </td>
                    <td class="py-3 text-right">
                        <UBadge
                            :color="
                                reconciliationStatusColor(
                                    day.reconciliation.status,
                                )
                            "
                            variant="subtle"
                            :label="
                                reconciliationStatusLabel(
                                    day.reconciliation.status,
                                )
                            "
                        />
                    </td>
                </tr>
            </tbody>
        </table>
    </div>
</template>
