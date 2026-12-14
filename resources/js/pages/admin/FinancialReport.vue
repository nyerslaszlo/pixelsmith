<script setup lang="ts">
import { computed, ref, watch } from 'vue';
import { Form, Head } from '@inertiajs/vue3';
import { trans } from 'laravel-vue-i18n';
import FinancialReportController from '@/actions/App/Http/Controllers/Admin/FinancialReportController';
import {
    formatReportAmount as formatAmount,
    formatReportDate as formatDate,
    formatReportNumber as formatNumber,
    reconciliationStatusColor as statusColor,
    reconciliationStatusLabel as statusLabel,
} from '@/lib/financial-report';
import type {
    DailyRow,
    FinancialDiscrepancy,
    FinancialRow,
    LocalTotals,
    ProviderAttribution,
    RangeReconciliation,
    TokenTotals,
} from '@/types/financial-report';
import FinancialReportDailyCards from '@/components/FinancialReportDailyCards.vue';
import FinancialReportDailyTable from '@/components/FinancialReportDailyTable.vue';
import FinancialReportProviderTotals from '@/components/FinancialReportProviderTotals.vue';
import FinancialReportUserCards from '@/components/FinancialReportUserCards.vue';
import FinancialReportUserTable from '@/components/FinancialReportUserTable.vue';

/** Two weeks keeps multi-month reports scannable without another server round trip. */
const DAILY_ROWS_PER_PAGE = 14;

const tokenLabels: Record<keyof TokenTotals, string> = {
    input_text_tokens: trans('Input text'),
    input_image_tokens: trans('Input image'),
    output_tokens: trans('Output'),
    reasoning_tokens: trans('Reasoning'),
};

const discrepancyTypeLabels: Record<string, string> = {
    provider_fingerprint_mismatch: trans('Provider credential mismatch'),
    missing_provider_fingerprint: trans('Missing provider credential'),
    missing_completion_timestamp: trans('Missing completion date'),
    legacy_completion_fallback: trans('Legacy completion date'),
    conflicting_completion_timestamps: trans('Conflicting completion dates'),
    missing_actual_charges: trans('Missing actual charges'),
    missing_usage: trans('Missing token usage'),
};

const props = defineProps<{
    filters: {
        start_date: string;
        end_date: string;
        user_id: number | null;
    };
    users: Array<{ id: number; name: string; email: string }>;
    usage: {
        available: boolean;
        warning: string | null;
        environment: string;
    };
    attribution: ProviderAttribution;
    totals: LocalTotals;
    rows: FinancialRow[];
    daily: DailyRow[];
    reconciliation?: RangeReconciliation;
    discrepancies: FinancialDiscrepancy[];
}>();

const selectedUserId = ref(
    props.filters.user_id === null ? 'all' : String(props.filters.user_id),
);
const dailyPage = ref(1);

const userItems = computed(() => [
    { label: trans('All users'), value: 'all' },
    ...props.users.map((user) => ({
        label: `${user.name} · ${user.email}`,
        value: String(user.id),
    })),
]);

const selectedUserName = computed(() => {
    if (props.filters.user_id === null) {
        return null;
    }

    return (
        props.users.find((user) => user.id === props.filters.user_id)?.name ??
        null
    );
});

const paginatedDaily = computed(() => {
    const offset = (dailyPage.value - 1) * DAILY_ROWS_PER_PAGE;

    return props.daily.slice(offset, offset + DAILY_ROWS_PER_PAGE);
});
const dailyRangeStart = computed(() =>
    props.daily.length === 0
        ? 0
        : (dailyPage.value - 1) * DAILY_ROWS_PER_PAGE + 1,
);
const dailyRangeEnd = computed(() =>
    Math.min(dailyPage.value * DAILY_ROWS_PER_PAGE, props.daily.length),
);

watch(
    () => props.filters.user_id,
    (userId) => {
        selectedUserId.value = userId === null ? 'all' : String(userId);
    },
);

watch(
    () => props.daily,
    () => {
        dailyPage.value = 1;
    },
);
</script>

<template>
    <div class="mx-auto w-full max-w-[96rem] space-y-8 p-4 sm:p-6 lg:p-8">
        <Head :title="$t('Financial report')" />

        <header
            class="flex flex-col items-start justify-between gap-2 border-b border-muted pb-5 sm:flex-row sm:items-end"
        >
            <div>
                <h1
                    class="text-2xl font-semibold tracking-tight text-highlighted"
                >
                    {{ $t('Financial report') }}
                </h1>
                <p class="mt-1 text-sm text-muted">
                    {{
                        $t(
                            'Inspect exact credit spend, provider cost and profit by UTC completion day.',
                        )
                    }}
                </p>
            </div>
            <UBadge
                v-if="reconciliation"
                :color="statusColor(reconciliation.status)"
                variant="subtle"
                size="lg"
                :label="statusLabel(reconciliation.status)"
            />
        </header>

        <section
            aria-labelledby="report-filters-heading"
            class="grid overflow-hidden rounded-[var(--ui-radius)] border border-muted bg-elevated lg:grid-cols-[minmax(12rem,16rem)_minmax(0,1fr)]"
        >
            <div
                class="border-b border-muted bg-[color-mix(in_oklab,var(--ui-bg-elevated)_62%,var(--ui-bg))] p-5 max-sm:p-4 lg:border-r lg:border-b-0"
            >
                <h2
                    id="report-filters-heading"
                    class="text-[0.9375rem] font-semibold tracking-[-0.01em] text-highlighted"
                >
                    {{ $t('Report filters') }}
                </h2>
                <p class="mt-1.5 text-xs leading-[1.35] text-muted">
                    {{
                        $t(
                            'Dates are inclusive and limited to 92 days. Provider completion timestamps determine the billing day.',
                        )
                    }}
                </p>
            </div>
            <Form
                :key="`${filters.start_date}-${filters.end_date}-${filters.user_id ?? 'all'}`"
                v-bind="FinancialReportController.index.form()"
                #default="{ errors, processing }"
                class="grid grid-cols-1 items-end gap-3 p-5 max-sm:p-4 sm:grid-cols-2 lg:grid-cols-3"
            >
                <UFormField
                    name="start_date"
                    :label="$t('Start date (UTC)')"
                    :error="errors.start_date"
                    required
                >
                    <UInput
                        name="start_date"
                        type="date"
                        :default-value="filters.start_date"
                        required
                        class="w-full"
                    />
                </UFormField>
                <UFormField
                    name="end_date"
                    :label="$t('End date (UTC)')"
                    :error="errors.end_date"
                    required
                >
                    <UInput
                        name="end_date"
                        type="date"
                        :default-value="filters.end_date"
                        required
                        class="w-full"
                    />
                </UFormField>
                <UFormField :label="$t('User')" :error="errors.user_id">
                    <input
                        type="hidden"
                        name="user_id"
                        :value="selectedUserId"
                        :disabled="selectedUserId === 'all'"
                    />
                    <USelect
                        v-model="selectedUserId"
                        :items="userItems"
                        class="w-full"
                    />
                </UFormField>
                <div
                    class="col-span-full mt-0.5 flex flex-wrap justify-end gap-2 border-t border-muted pt-3 max-sm:justify-stretch"
                >
                    <UButton
                        type="submit"
                        :loading="processing"
                        :label="$t('Apply filters')"
                    />
                    <UButton
                        :to="FinancialReportController.index().url"
                        color="neutral"
                        variant="ghost"
                        :label="$t('Reset')"
                    />
                </div>
            </Form>
        </section>

        <UAlert
            v-if="usage.warning"
            color="warning"
            variant="subtle"
            icon="i-lucide-triangle-alert"
            :title="$t('Usage reconciliation unavailable')"
            :description="usage.warning"
        />

        <UAlert
            v-if="attribution.excluded_generation_count > 0"
            color="warning"
            variant="subtle"
            icon="i-lucide-key-round"
            :title="$t('Some local records use another provider environment')"
            :description="
                $t(
                    ':count records are excluded from current-key reconciliation (:legacy legacy, :different different key or base URL). They remain in local selected-range and per-user totals.',
                    {
                        count: formatNumber(
                            attribution.excluded_generation_count,
                        ),
                        legacy: formatNumber(
                            attribution.legacy_generation_count,
                        ),
                        different: formatNumber(
                            attribution.different_fingerprint_count,
                        ),
                    },
                )
            "
        />

        <section aria-labelledby="selected-totals-heading">
            <div class="flex flex-wrap items-center justify-between gap-3">
                <div>
                    <h2
                        id="selected-totals-heading"
                        class="text-base font-semibold text-highlighted"
                    >
                        {{ $t('Selected-range totals') }}
                    </h2>
                    <p class="mt-1 text-sm text-muted">
                        <template v-if="selectedUserName">
                            {{
                                $t('Pixelsmith records for :name only.', {
                                    name: selectedUserName,
                                })
                            }}
                        </template>
                        <template v-else>
                            {{ $t('Pixelsmith records for all users.') }}
                        </template>
                    </p>
                </div>
                <span class="text-sm text-muted">
                    {{ formatDate(filters.start_date) }} –
                    {{ formatDate(filters.end_date) }}
                </span>
            </div>
            <dl
                class="mt-4 grid grid-cols-2 gap-y-6 border-y border-muted py-5 sm:grid-cols-4"
            >
                <div class="px-4 first:pl-0">
                    <dt class="text-xs text-muted">
                        {{ $t('Successful Generations') }}
                    </dt>
                    <dd
                        class="mt-1 text-xl font-semibold text-highlighted tabular-nums"
                    >
                        {{ formatNumber(totals.generation_count) }}
                    </dd>
                </div>
                <div class="px-4 sm:border-l sm:border-muted">
                    <dt class="text-xs text-muted">{{ $t('Credit Spend') }}</dt>
                    <dd
                        class="mt-1 text-xl font-semibold text-highlighted tabular-nums"
                    >
                        {{ formatAmount(totals.credit_spend) }}
                    </dd>
                </div>
                <div class="px-4 sm:border-l sm:border-muted">
                    <dt class="text-xs text-muted">
                        {{ $t('Provider Cost') }}
                    </dt>
                    <dd
                        class="mt-1 text-xl font-semibold text-highlighted tabular-nums"
                    >
                        {{ formatAmount(totals.provider_cost) }}
                    </dd>
                </div>
                <div class="px-4 sm:border-l sm:border-muted">
                    <dt class="text-xs text-muted">{{ $t('Profit') }}</dt>
                    <dd
                        class="mt-1 text-xl font-semibold tabular-nums"
                        :class="
                            totals.profit.startsWith('-')
                                ? 'text-error'
                                : 'text-highlighted'
                        "
                    >
                        {{ formatAmount(totals.profit) }}
                    </dd>
                </div>
            </dl>
        </section>

        <section
            v-if="reconciliation"
            aria-labelledby="range-reconciliation-heading"
            class="space-y-4"
        >
            <div>
                <div class="flex flex-wrap items-center gap-3">
                    <h2
                        id="range-reconciliation-heading"
                        class="text-base font-semibold text-highlighted"
                    >
                        {{ $t('Usage Report reconciliation') }}
                    </h2>
                    <UBadge
                        :color="statusColor(reconciliation.status)"
                        variant="subtle"
                        :label="statusLabel(reconciliation.status)"
                    />
                </div>
                <p class="mt-1 max-w-3xl text-sm leading-6 text-muted">
                    {{
                        $t(
                            'Compare Pixelsmith’s records for all users in this date range with usage reported by the :environment Pixelforge account. Configuration :fingerprint identifies the API setup used for this check. Pixelforge reports one total per API key, so these figures cannot verify or distribute costs between individual users.',
                            {
                                environment: usage.environment,
                                fingerprint: `${attribution.fingerprint.slice(0, 12)}…`,
                            },
                        )
                    }}
                </p>
            </div>

            <FinancialReportProviderTotals
                :local="reconciliation.local"
                :provider-total="reconciliation.provider_total"
                :provider-daily-total="reconciliation.provider_daily_total"
            />

            <div
                v-if="reconciliation.provider_total_difference"
                class="overflow-x-auto"
            >
                <table class="w-full min-w-2xl text-sm">
                    <caption
                        class="text-left text-sm font-medium text-highlighted"
                    >
                        {{
                            $t(
                                'Pixelsmith difference from the Pixelforge total',
                            )
                        }}
                    </caption>
                    <thead
                        class="border-b border-muted text-left text-xs text-muted"
                    >
                        <tr>
                            <th scope="col" class="py-2 pr-4 font-medium">
                                {{ $t('Measure') }}
                            </th>
                            <th
                                scope="col"
                                class="py-2 pr-4 text-right font-medium"
                            >
                                {{ $t('Local') }}
                            </th>
                            <th
                                scope="col"
                                class="py-2 pr-4 text-right font-medium"
                            >
                                {{ $t('Provider') }}
                            </th>
                            <th scope="col" class="py-2 text-right font-medium">
                                {{ $t('Difference') }}
                            </th>
                        </tr>
                    </thead>
                    <tbody class="divide-y divide-muted">
                        <tr>
                            <th
                                scope="row"
                                class="py-2 pr-4 text-left font-medium"
                            >
                                {{ $t('Generations') }}
                            </th>
                            <td class="py-2 pr-4 text-right tabular-nums">
                                {{
                                    formatNumber(
                                        reconciliation.local.generation_count,
                                    )
                                }}
                            </td>
                            <td class="py-2 pr-4 text-right tabular-nums">
                                {{
                                    formatNumber(
                                        reconciliation.provider_total
                                            ?.generations ?? null,
                                    )
                                }}
                            </td>
                            <td class="py-2 text-right tabular-nums">
                                {{
                                    formatNumber(
                                        reconciliation.provider_total_difference
                                            .generation_count,
                                    )
                                }}
                            </td>
                        </tr>
                        <tr>
                            <th
                                scope="row"
                                class="py-2 pr-4 text-left font-medium"
                            >
                                {{ $t('Provider Cost') }}
                            </th>
                            <td class="py-2 pr-4 text-right tabular-nums">
                                {{
                                    formatAmount(
                                        reconciliation.local.provider_cost,
                                    )
                                }}
                            </td>
                            <td class="py-2 pr-4 text-right tabular-nums">
                                {{
                                    formatAmount(
                                        reconciliation.provider_total
                                            ?.cost_usd ?? null,
                                    )
                                }}
                            </td>
                            <td class="py-2 text-right tabular-nums">
                                {{
                                    formatAmount(
                                        reconciliation.provider_total_difference
                                            .provider_cost,
                                    )
                                }}
                            </td>
                        </tr>
                        <tr v-for="(label, key) in tokenLabels" :key="key">
                            <th
                                scope="row"
                                class="py-2 pr-4 text-left font-medium"
                            >
                                {{ label }} {{ $t('tokens') }}
                            </th>
                            <td class="py-2 pr-4 text-right tabular-nums">
                                {{
                                    formatNumber(
                                        reconciliation.local.tokens[key],
                                    )
                                }}
                            </td>
                            <td class="py-2 pr-4 text-right tabular-nums">
                                {{
                                    formatNumber(
                                        reconciliation.provider_total?.[key] ??
                                            null,
                                    )
                                }}
                            </td>
                            <td class="py-2 text-right tabular-nums">
                                {{
                                    formatNumber(
                                        reconciliation.provider_total_difference
                                            .tokens[key],
                                    )
                                }}
                            </td>
                        </tr>
                    </tbody>
                </table>
                <p
                    v-if="
                        reconciliation.provider_total_difference
                            .tokens_status === 'incomplete'
                    "
                    class="mt-2 text-xs text-muted"
                >
                    {{
                        $t(
                            'Some local token usage is missing. Token differences describe available records and are not used to declare a mismatch.',
                        )
                    }}
                </p>
            </div>
        </section>

        <section
            aria-labelledby="daily-reconciliation-heading"
            class="space-y-4"
        >
            <div>
                <h2
                    id="daily-reconciliation-heading"
                    class="text-base font-semibold text-highlighted"
                >
                    {{ $t('Daily financial totals') }}
                </h2>
                <p class="mt-1 text-sm text-muted">
                    {{
                        $t(
                            'For each day, compare what Pixelsmith recorded for all users with the usage Pixelforge reported for the current API setup. Records from another API setup remain in the per-user and selected-range totals. Days with no Pixelforge usage are still shown.',
                        )
                    }}
                </p>
            </div>

            <FinancialReportDailyTable :daily="paginatedDaily" />
            <FinancialReportDailyCards :daily="paginatedDaily" />

            <nav
                v-if="daily.length > DAILY_ROWS_PER_PAGE"
                :aria-label="$t('Daily report pages')"
                class="flex flex-col gap-4 border-t border-muted pt-4 sm:flex-row sm:items-center sm:justify-between"
            >
                <p class="text-sm text-muted tabular-nums">
                    {{
                        $t('Showing :start–:end of :total days', {
                            start: formatNumber(dailyRangeStart),
                            end: formatNumber(dailyRangeEnd),
                            total: formatNumber(daily.length),
                        })
                    }}
                </p>
                <UPagination
                    v-model:page="dailyPage"
                    :total="daily.length"
                    :items-per-page="DAILY_ROWS_PER_PAGE"
                    :sibling-count="1"
                    :show-controls="false"
                    variant="ghost"
                    active-variant="soft"
                />
            </nav>
        </section>

        <section aria-labelledby="per-user-heading" class="space-y-4">
            <div>
                <h2
                    id="per-user-heading"
                    class="text-base font-semibold text-highlighted"
                >
                    {{ $t('UTC day and user') }}
                </h2>
                <p class="mt-1 text-sm text-muted">
                    {{
                        $t(
                            'These figures come only from Pixelsmith Generation records. Pixelforge does not verify individual user rows.',
                        )
                    }}
                </p>
            </div>

            <FinancialReportUserTable :rows="rows" />
            <FinancialReportUserCards :rows="rows" />
            <div
                v-if="!rows.length"
                class="grid justify-items-center gap-3 border-y border-muted px-6 py-10 text-center"
            >
                <UIcon name="i-lucide-receipt-text" class="size-6 text-muted" />
                <p class="text-sm font-medium text-highlighted">
                    {{ $t('No billable Generations in this selection') }}
                </p>
                <p class="max-w-md text-sm text-muted">
                    {{
                        $t(
                            'Try a wider date range or choose another user. Failed Generations and estimates never appear as spend.',
                        )
                    }}
                </p>
            </div>
        </section>

        <section
            v-if="discrepancies.length"
            aria-labelledby="discrepancies-heading"
        >
            <details class="border-y border-muted py-4">
                <summary
                    class="flex cursor-pointer items-center justify-between gap-4 focus-visible:outline-2 focus-visible:outline-offset-4 focus-visible:outline-primary"
                >
                    <span>
                        <h2
                            id="discrepancies-heading"
                            class="inline text-base font-semibold text-highlighted"
                        >
                            {{ $t('Local record discrepancies') }}
                        </h2>
                        <span class="ml-2 text-sm text-muted">{{
                            formatNumber(discrepancies.length)
                        }}</span>
                    </span>
                    <UIcon
                        name="i-lucide-chevron-down"
                        class="size-4 text-muted"
                    />
                </summary>
                <p class="mt-3 max-w-3xl text-sm text-muted">
                    {{
                        $t(
                            'These records need investigation. The report never assigns a different billing day or rewrites Generation history to force agreement.',
                        )
                    }}
                </p>
                <ul class="mt-4 divide-y divide-muted">
                    <li
                        v-for="discrepancy in discrepancies"
                        :key="`${discrepancy.generation_uuid}-${discrepancy.type}`"
                        class="py-4"
                    >
                        <div class="flex flex-wrap items-center gap-2 text-sm">
                            <span class="font-medium text-highlighted">{{
                                discrepancy.user.name
                            }}</span>
                            <span v-if="discrepancy.date" class="text-muted">{{
                                formatDate(discrepancy.date)
                            }}</span>
                            <UBadge
                                color="warning"
                                variant="subtle"
                                :label="
                                    discrepancyTypeLabels[discrepancy.type] ??
                                    discrepancy.type
                                "
                            />
                        </div>
                        <p class="mt-2 text-sm text-muted">
                            {{ discrepancy.message }}
                        </p>
                        <p class="mt-1 font-mono text-xs break-all text-muted">
                            {{ discrepancy.generation_uuid }}
                        </p>
                    </li>
                </ul>
            </details>
        </section>
    </div>
</template>
