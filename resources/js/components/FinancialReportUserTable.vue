<script setup lang="ts">
import {
    formatReportAmount,
    formatReportDate,
    formatReportNumber,
} from '@/lib/financial-report';
import type { FinancialRow } from '@/types/financial-report';

defineProps<{ rows: FinancialRow[] }>();
</script>

<template>
    <div v-if="rows.length" class="hidden overflow-x-auto md:block">
        <table class="w-full min-w-3xl text-sm">
            <thead class="border-b border-muted text-left text-xs text-muted">
                <tr>
                    <th scope="col" class="py-2 pr-4 font-medium">
                        {{ $t('UTC day') }}
                    </th>
                    <th scope="col" class="py-2 pr-4 font-medium">
                        {{ $t('User') }}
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
                    <th scope="col" class="py-2 text-right font-medium">
                        {{ $t('Profit') }}
                    </th>
                </tr>
            </thead>
            <tbody class="divide-y divide-muted">
                <tr v-for="row in rows" :key="`${row.date}-${row.user.id}`">
                    <th
                        scope="row"
                        class="py-3 pr-4 text-left font-medium whitespace-nowrap"
                    >
                        {{ formatReportDate(row.date) }}
                    </th>
                    <td class="py-3 pr-4">
                        <span class="block font-medium text-highlighted">{{
                            row.user.name
                        }}</span>
                        <span class="block text-xs text-muted">{{
                            row.user.email
                        }}</span>
                    </td>
                    <td class="py-3 pr-4 text-right tabular-nums">
                        {{ formatReportNumber(row.generation_count) }}
                    </td>
                    <td class="py-3 pr-4 text-right tabular-nums">
                        {{ formatReportAmount(row.credit_spend) }}
                    </td>
                    <td class="py-3 pr-4 text-right tabular-nums">
                        {{ formatReportAmount(row.provider_cost) }}
                    </td>
                    <td
                        class="py-3 text-right tabular-nums"
                        :class="row.profit.startsWith('-') ? 'text-error' : ''"
                    >
                        {{ formatReportAmount(row.profit) }}
                    </td>
                </tr>
            </tbody>
        </table>
    </div>
</template>
