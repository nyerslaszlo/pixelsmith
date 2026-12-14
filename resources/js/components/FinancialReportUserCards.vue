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
    <div
        v-if="rows.length"
        class="divide-y divide-muted border-y border-muted md:hidden"
    >
        <article
            v-for="row in rows"
            :key="`${row.date}-${row.user.id}`"
            class="space-y-3 py-5"
        >
            <div>
                <h3 class="font-medium text-highlighted">
                    {{ row.user.name }}
                </h3>
                <p class="text-xs text-muted">
                    {{ formatReportDate(row.date) }} · {{ row.user.email }}
                </p>
            </div>
            <dl class="grid grid-cols-2 gap-x-4 gap-y-3 text-sm">
                <div>
                    <dt class="text-xs text-muted">
                        {{ $t('Successful Generations') }}
                    </dt>
                    <dd class="mt-1 tabular-nums">
                        {{ formatReportNumber(row.generation_count) }}
                    </dd>
                </div>
                <div>
                    <dt class="text-xs text-muted">{{ $t('Credit Spend') }}</dt>
                    <dd class="mt-1 tabular-nums">
                        {{ formatReportAmount(row.credit_spend) }}
                    </dd>
                </div>
                <div>
                    <dt class="text-xs text-muted">
                        {{ $t('Provider Cost') }}
                    </dt>
                    <dd class="mt-1 tabular-nums">
                        {{ formatReportAmount(row.provider_cost) }}
                    </dd>
                </div>
                <div>
                    <dt class="text-xs text-muted">{{ $t('Profit') }}</dt>
                    <dd
                        class="mt-1 tabular-nums"
                        :class="row.profit.startsWith('-') ? 'text-error' : ''"
                    >
                        {{ formatReportAmount(row.profit) }}
                    </dd>
                </div>
            </dl>
        </article>
    </div>
</template>
