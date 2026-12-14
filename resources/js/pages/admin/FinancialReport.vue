<script setup lang="ts">
import { Form, Head } from '@inertiajs/vue3';
import { trans } from 'laravel-vue-i18n';
import { computed, ref, watch } from 'vue';
import FinancialReportController from '@/actions/App/Http/Controllers/Admin/FinancialReportController';
import { index } from '@/routes/admin/financial-report';

type TokenTotals = {
    input_text_tokens: number;
    input_image_tokens: number;
    output_tokens: number;
    reasoning_tokens: number;
};

type ProviderTotals = TokenTotals & {
    generations: number;
    cost_usd: string;
};

type ProviderDay = ProviderTotals & {
    date: string;
};

type LocalTotals = {
    generation_count: number;
    credit_spend: string;
    provider_cost: string;
    profit: string;
};

type DailyRow = LocalTotals & {
    date: string;
    tokens: TokenTotals;
    tokens_complete: boolean;
    discrepancy_count: number;
    provider: ProviderDay | null;
    reconciliation: {
        status: ReconciliationStatus;
        generation_count_difference: number | null;
        provider_cost_difference: string | null;
        token_differences: TokenTotals | null;
        tokens_status: 'available' | 'incomplete' | 'unavailable';
    };
};

type ReconciliationStatus = 'match' | 'mismatch' | 'unavailable';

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
    totals: LocalTotals;
    rows: Array<
        LocalTotals & {
            date: string;
            user: { id: number; name: string; email: string };
        }
    >;
    daily: DailyRow[];
    reconciliation: {
        status: ReconciliationStatus;
        local: LocalTotals & {
            tokens: TokenTotals;
            tokens_complete: boolean;
        };
        provider_total: ProviderTotals | null;
        provider_daily_total: ProviderTotals | null;
        provider_total_difference: {
            generation_count: number;
            provider_cost: string;
            tokens: TokenTotals;
            tokens_status: 'available' | 'incomplete';
        } | null;
        provider_daily_difference: {
            generation_count: number;
            provider_cost: string;
            tokens: TokenTotals;
            tokens_status: 'available' | 'incomplete';
        } | null;
    };
    discrepancies: Array<{
        generation_uuid: string;
        user: { id: number; name: string };
        date: string | null;
        type: string;
        message: string;
    }>;
}>();

defineOptions({
    layout: {
        breadcrumbs: [
            {
                title: trans('Financial report'),
                href: index(),
            },
        ],
    },
});

const tokenLabels: Record<keyof TokenTotals, string> = {
    input_text_tokens: trans('Input text'),
    input_image_tokens: trans('Input image'),
    output_tokens: trans('Output'),
    reasoning_tokens: trans('Reasoning'),
};

const userItems = computed(() => [
    { label: trans('All users'), value: 'all' },
    ...props.users.map((user) => ({
        label: `${user.name} · ${user.email}`,
        value: String(user.id),
    })),
]);

const selectedUserId = ref(
    props.filters.user_id === null ? 'all' : String(props.filters.user_id),
);

watch(
    () => props.filters.user_id,
    (userId) => {
        selectedUserId.value = userId === null ? 'all' : String(userId);
    },
);

const selectedUserName = computed(() => {
    if (props.filters.user_id === null) {
        return null;
    }

    return (
        props.users.find((user) => user.id === props.filters.user_id)?.name ??
        null
    );
});

function formatDate(date: string): string {
    return new Date(`${date}T00:00:00Z`).toLocaleDateString('en', {
        month: 'short',
        day: 'numeric',
        year: 'numeric',
        timeZone: 'UTC',
    });
}

function formatAmount(value: string | null): string {
    if (value === null) {
        return '—';
    }

    const negative = value.startsWith('-');
    const unsigned = negative ? value.slice(1) : value;
    const [whole, fraction = ''] = unsigned.split('.');
    const decimals = fraction.replace(/0+$/, '');

    return `${negative ? '-' : ''}$${whole}.${decimals || '0'}`;
}

function formatNumber(value: number | null): string {
    return value === null ? '—' : new Intl.NumberFormat('en').format(value);
}

function tokenTotal(tokens: TokenTotals): number {
    return (
        tokens.input_text_tokens +
        tokens.input_image_tokens +
        tokens.output_tokens +
        tokens.reasoning_tokens
    );
}

function tokenDifference(day: DailyRow): number | null {
    if (
        day.provider === null ||
        day.reconciliation.token_differences === null
    ) {
        return null;
    }

    return tokenTotal(day.reconciliation.token_differences);
}

function statusColor(
    status: ReconciliationStatus,
): 'success' | 'error' | 'neutral' {
    if (status === 'match') {
        return 'success';
    }

    return status === 'mismatch' ? 'error' : 'neutral';
}

function statusLabel(status: ReconciliationStatus): string {
    return trans(status.charAt(0).toUpperCase() + status.slice(1));
}
</script>

<template>
    <Head :title="$t('Financial report')" />

    <div class="history-list-page space-y-8">
        <header class="history-header">
            <div>
                <h1>{{ $t('Financial report') }}</h1>
                <p>
                    {{
                        $t(
                            'Inspect exact credit spend, provider cost and profit by UTC completion day.',
                        )
                    }}
                </p>
            </div>
            <UBadge
                :color="statusColor(reconciliation.status)"
                variant="subtle"
                size="lg"
                :label="statusLabel(reconciliation.status)"
            />
        </header>

        <section
            aria-labelledby="report-filters-heading"
            class="border-b border-muted pb-6"
        >
            <h2
                id="report-filters-heading"
                class="text-base font-semibold text-highlighted"
            >
                {{ $t('Report filters') }}
            </h2>
            <Form
                :key="`${filters.start_date}-${filters.end_date}-${filters.user_id ?? 'all'}`"
                v-bind="FinancialReportController.index.form()"
                class="mt-4 grid items-end gap-4 sm:grid-cols-2 lg:grid-cols-[1fr_1fr_1.5fr_auto]"
                #default="{ errors, processing }"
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
                        class="w-full"
                        required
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
                        class="w-full"
                        required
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
                <div class="flex gap-2">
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
            <p class="mt-3 text-xs text-muted">
                {{
                    $t(
                        'Dates are inclusive and limited to 92 days. Provider completion timestamps determine the billing day.',
                    )
                }}
            </p>
        </section>

        <UAlert
            v-if="usage.warning"
            color="warning"
            variant="subtle"
            icon="i-lucide-triangle-alert"
            :title="$t('Usage reconciliation unavailable')"
            :description="usage.warning"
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
                <p class="mt-1 max-w-3xl text-sm text-muted">
                    {{
                        $t(
                            'Reconciles all Pixelsmith users in the selected range against the :environment Pixelforge API key. Per-user figures are never allocated from or verified by the per-key provider aggregate.',
                            { environment: usage.environment },
                        )
                    }}
                </p>
            </div>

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
                                {{
                                    formatNumber(
                                        reconciliation.local.generation_count,
                                    )
                                }}
                            </dd>
                        </div>
                        <div class="flex justify-between gap-4">
                            <dt class="text-muted">
                                {{ $t('Provider Cost') }}
                            </dt>
                            <dd class="tabular-nums">
                                {{
                                    formatAmount(
                                        reconciliation.local.provider_cost,
                                    )
                                }}
                            </dd>
                        </div>
                        <div class="flex justify-between gap-4">
                            <dt class="text-muted">{{ $t('Total tokens') }}</dt>
                            <dd class="tabular-nums">
                                {{
                                    formatNumber(
                                        tokenTotal(reconciliation.local.tokens),
                                    )
                                }}
                            </dd>
                        </div>
                    </dl>
                </div>
                <div class="border-t border-muted py-4 md:border-t-0 md:px-5">
                    <h3 class="text-sm font-medium text-highlighted">
                        {{ $t('Pixelforge total') }}
                    </h3>
                    <dl
                        v-if="reconciliation.provider_total"
                        class="mt-3 space-y-2 text-sm"
                    >
                        <div class="flex justify-between gap-4">
                            <dt class="text-muted">{{ $t('Generations') }}</dt>
                            <dd class="tabular-nums">
                                {{
                                    formatNumber(
                                        reconciliation.provider_total
                                            .generations,
                                    )
                                }}
                            </dd>
                        </div>
                        <div class="flex justify-between gap-4">
                            <dt class="text-muted">{{ $t('cost_usd') }}</dt>
                            <dd class="tabular-nums">
                                {{
                                    formatAmount(
                                        reconciliation.provider_total.cost_usd,
                                    )
                                }}
                            </dd>
                        </div>
                        <div class="flex justify-between gap-4">
                            <dt class="text-muted">{{ $t('Total tokens') }}</dt>
                            <dd class="tabular-nums">
                                {{
                                    formatNumber(
                                        tokenTotal(
                                            reconciliation.provider_total,
                                        ),
                                    )
                                }}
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
                    <dl
                        v-if="reconciliation.provider_daily_total"
                        class="mt-3 space-y-2 text-sm"
                    >
                        <div class="flex justify-between gap-4">
                            <dt class="text-muted">{{ $t('Generations') }}</dt>
                            <dd class="tabular-nums">
                                {{
                                    formatNumber(
                                        reconciliation.provider_daily_total
                                            .generations,
                                    )
                                }}
                            </dd>
                        </div>
                        <div class="flex justify-between gap-4">
                            <dt class="text-muted">{{ $t('cost_usd') }}</dt>
                            <dd class="tabular-nums">
                                {{
                                    formatAmount(
                                        reconciliation.provider_daily_total
                                            .cost_usd,
                                    )
                                }}
                            </dd>
                        </div>
                        <div class="flex justify-between gap-4">
                            <dt class="text-muted">{{ $t('Total tokens') }}</dt>
                            <dd class="tabular-nums">
                                {{
                                    formatNumber(
                                        tokenTotal(
                                            reconciliation.provider_daily_total,
                                        ),
                                    )
                                }}
                            </dd>
                        </div>
                    </dl>
                    <p v-else class="mt-3 text-sm text-muted">
                        {{ $t('Provider figures are unavailable.') }}
                    </p>
                </div>
            </div>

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
                    {{ $t('Daily financial totals and reconciliation') }}
                </h2>
                <p class="mt-1 text-sm text-muted">
                    {{
                        $t(
                            'Daily rows always cover every user so provider zero-usage days and mismatches remain visible.',
                        )
                    }}
                </p>
            </div>

            <div class="hidden overflow-x-auto md:block">
                <table class="w-full min-w-6xl text-sm">
                    <thead
                        class="border-b border-muted text-left text-xs text-muted"
                    >
                        <tr>
                            <th scope="col" class="py-2 pr-4 font-medium">
                                {{ $t('UTC day') }}
                            </th>
                            <th
                                scope="col"
                                class="py-2 pr-4 text-right font-medium"
                            >
                                {{ $t('Generations') }}
                            </th>
                            <th
                                scope="col"
                                class="py-2 pr-4 text-right font-medium"
                            >
                                {{ $t('Credit Spend') }}
                            </th>
                            <th
                                scope="col"
                                class="py-2 pr-4 text-right font-medium"
                            >
                                {{ $t('Provider Cost') }}
                            </th>
                            <th
                                scope="col"
                                class="py-2 pr-4 text-right font-medium"
                            >
                                {{ $t('Profit') }}
                            </th>
                            <th
                                scope="col"
                                class="py-2 pr-4 text-right font-medium"
                            >
                                {{ $t('Pixelforge cost_usd') }}
                            </th>
                            <th
                                scope="col"
                                class="py-2 pr-4 text-right font-medium"
                            >
                                {{ $t('Cost difference') }}
                            </th>
                            <th
                                scope="col"
                                class="py-2 pr-4 text-right font-medium"
                            >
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
                                {{ formatDate(day.date) }}
                                <span
                                    v-if="day.discrepancy_count"
                                    class="block text-xs font-normal text-warning"
                                >
                                    {{
                                        $t(':count discrepancies', {
                                            count: formatNumber(
                                                day.discrepancy_count,
                                            ),
                                        })
                                    }}
                                </span>
                            </th>
                            <td class="py-3 pr-4 text-right tabular-nums">
                                {{ formatNumber(day.generation_count) }}
                                <span
                                    v-if="day.provider"
                                    class="block text-xs text-muted"
                                >
                                    /
                                    {{ formatNumber(day.provider.generations) }}
                                </span>
                            </td>
                            <td class="py-3 pr-4 text-right tabular-nums">
                                {{ formatAmount(day.credit_spend) }}
                            </td>
                            <td class="py-3 pr-4 text-right tabular-nums">
                                {{ formatAmount(day.provider_cost) }}
                            </td>
                            <td
                                class="py-3 pr-4 text-right tabular-nums"
                                :class="
                                    day.profit.startsWith('-')
                                        ? 'text-error'
                                        : ''
                                "
                            >
                                {{ formatAmount(day.profit) }}
                            </td>
                            <td class="py-3 pr-4 text-right tabular-nums">
                                {{
                                    formatAmount(day.provider?.cost_usd ?? null)
                                }}
                            </td>
                            <td class="py-3 pr-4 text-right tabular-nums">
                                {{
                                    formatAmount(
                                        day.reconciliation
                                            .provider_cost_difference,
                                    )
                                }}
                            </td>
                            <td class="py-3 pr-4 text-right tabular-nums">
                                {{ formatNumber(tokenTotal(day.tokens)) }} /
                                {{
                                    formatNumber(
                                        day.provider
                                            ? tokenTotal(day.provider)
                                            : null,
                                    )
                                }}
                                <span
                                    v-if="tokenDifference(day) !== null"
                                    class="block text-xs text-muted"
                                >
                                    {{
                                        $t('Difference: :count', {
                                            count: formatNumber(
                                                tokenDifference(day),
                                            ),
                                        })
                                    }}
                                </span>
                            </td>
                            <td class="py-3 text-right">
                                <UBadge
                                    :color="
                                        statusColor(day.reconciliation.status)
                                    "
                                    variant="subtle"
                                    :label="
                                        statusLabel(day.reconciliation.status)
                                    "
                                />
                            </td>
                        </tr>
                    </tbody>
                </table>
            </div>

            <div class="divide-y divide-muted border-y border-muted md:hidden">
                <article
                    v-for="day in daily"
                    :key="day.date"
                    class="space-y-3 py-5"
                >
                    <div class="flex items-center justify-between gap-3">
                        <h3 class="font-medium text-highlighted">
                            {{ formatDate(day.date) }}
                        </h3>
                        <UBadge
                            :color="statusColor(day.reconciliation.status)"
                            variant="subtle"
                            :label="statusLabel(day.reconciliation.status)"
                        />
                    </div>
                    <dl class="grid grid-cols-2 gap-x-4 gap-y-3 text-sm">
                        <div>
                            <dt class="text-xs text-muted">
                                {{ $t('Generations local / provider') }}
                            </dt>
                            <dd class="mt-1 tabular-nums">
                                {{ formatNumber(day.generation_count) }} /
                                {{
                                    formatNumber(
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
                                {{ formatNumber(tokenTotal(day.tokens)) }} /
                                {{
                                    formatNumber(
                                        day.provider
                                            ? tokenTotal(day.provider)
                                            : null,
                                    )
                                }}
                            </dd>
                        </div>
                        <div>
                            <dt class="text-xs text-muted">
                                {{ $t('Credit Spend') }}
                            </dt>
                            <dd class="mt-1 tabular-nums">
                                {{ formatAmount(day.credit_spend) }}
                            </dd>
                        </div>
                        <div>
                            <dt class="text-xs text-muted">
                                {{ $t('Profit') }}
                            </dt>
                            <dd
                                class="mt-1 tabular-nums"
                                :class="
                                    day.profit.startsWith('-')
                                        ? 'text-error'
                                        : ''
                                "
                            >
                                {{ formatAmount(day.profit) }}
                            </dd>
                        </div>
                        <div>
                            <dt class="text-xs text-muted">
                                {{ $t('Provider Cost') }}
                            </dt>
                            <dd class="mt-1 tabular-nums">
                                {{ formatAmount(day.provider_cost) }}
                            </dd>
                        </div>
                        <div>
                            <dt class="text-xs text-muted">
                                {{ $t('Pixelforge cost_usd') }}
                            </dt>
                            <dd class="mt-1 tabular-nums">
                                {{
                                    formatAmount(day.provider?.cost_usd ?? null)
                                }}
                            </dd>
                        </div>
                        <div>
                            <dt class="text-xs text-muted">
                                {{ $t('Cost difference') }}
                            </dt>
                            <dd class="mt-1 tabular-nums">
                                {{
                                    formatAmount(
                                        day.reconciliation
                                            .provider_cost_difference,
                                    )
                                }}
                            </dd>
                        </div>
                        <div>
                            <dt class="text-xs text-muted">
                                {{ $t('Token difference') }}
                            </dt>
                            <dd class="mt-1 tabular-nums">
                                {{ formatNumber(tokenDifference(day)) }}
                            </dd>
                        </div>
                    </dl>
                    <p
                        v-if="day.discrepancy_count"
                        class="text-xs text-warning"
                    >
                        {{
                            $t(':count completion or usage discrepancies', {
                                count: formatNumber(day.discrepancy_count),
                            })
                        }}
                    </p>
                </article>
            </div>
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

            <div v-if="rows.length" class="hidden overflow-x-auto md:block">
                <table class="w-full min-w-3xl text-sm">
                    <thead
                        class="border-b border-muted text-left text-xs text-muted"
                    >
                        <tr>
                            <th scope="col" class="py-2 pr-4 font-medium">
                                {{ $t('UTC day') }}
                            </th>
                            <th scope="col" class="py-2 pr-4 font-medium">
                                {{ $t('User') }}
                            </th>
                            <th
                                scope="col"
                                class="py-2 pr-4 text-right font-medium"
                            >
                                {{ $t('Generations') }}
                            </th>
                            <th
                                scope="col"
                                class="py-2 pr-4 text-right font-medium"
                            >
                                {{ $t('Credit Spend') }}
                            </th>
                            <th
                                scope="col"
                                class="py-2 pr-4 text-right font-medium"
                            >
                                {{ $t('Provider Cost') }}
                            </th>
                            <th scope="col" class="py-2 text-right font-medium">
                                {{ $t('Profit') }}
                            </th>
                        </tr>
                    </thead>
                    <tbody class="divide-y divide-muted">
                        <tr
                            v-for="row in rows"
                            :key="`${row.date}-${row.user.id}`"
                        >
                            <th
                                scope="row"
                                class="py-3 pr-4 text-left font-medium whitespace-nowrap"
                            >
                                {{ formatDate(row.date) }}
                            </th>
                            <td class="py-3 pr-4">
                                <span
                                    class="block font-medium text-highlighted"
                                    >{{ row.user.name }}</span
                                >
                                <span class="block text-xs text-muted">{{
                                    row.user.email
                                }}</span>
                            </td>
                            <td class="py-3 pr-4 text-right tabular-nums">
                                {{ formatNumber(row.generation_count) }}
                            </td>
                            <td class="py-3 pr-4 text-right tabular-nums">
                                {{ formatAmount(row.credit_spend) }}
                            </td>
                            <td class="py-3 pr-4 text-right tabular-nums">
                                {{ formatAmount(row.provider_cost) }}
                            </td>
                            <td
                                class="py-3 text-right tabular-nums"
                                :class="
                                    row.profit.startsWith('-')
                                        ? 'text-error'
                                        : ''
                                "
                            >
                                {{ formatAmount(row.profit) }}
                            </td>
                        </tr>
                    </tbody>
                </table>
            </div>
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
                            {{ formatDate(row.date) }} · {{ row.user.email }}
                        </p>
                    </div>
                    <dl class="grid grid-cols-2 gap-x-4 gap-y-3 text-sm">
                        <div>
                            <dt class="text-xs text-muted">
                                {{ $t('Successful Generations') }}
                            </dt>
                            <dd class="mt-1 tabular-nums">
                                {{ formatNumber(row.generation_count) }}
                            </dd>
                        </div>
                        <div>
                            <dt class="text-xs text-muted">
                                {{ $t('Credit Spend') }}
                            </dt>
                            <dd class="mt-1 tabular-nums">
                                {{ formatAmount(row.credit_spend) }}
                            </dd>
                        </div>
                        <div>
                            <dt class="text-xs text-muted">
                                {{ $t('Provider Cost') }}
                            </dt>
                            <dd class="mt-1 tabular-nums">
                                {{ formatAmount(row.provider_cost) }}
                            </dd>
                        </div>
                        <div>
                            <dt class="text-xs text-muted">
                                {{ $t('Profit') }}
                            </dt>
                            <dd
                                class="mt-1 tabular-nums"
                                :class="
                                    row.profit.startsWith('-')
                                        ? 'text-error'
                                        : ''
                                "
                            >
                                {{ formatAmount(row.profit) }}
                            </dd>
                        </div>
                    </dl>
                </article>
            </div>
            <div
                v-else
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
                                :label="discrepancy.type.replaceAll('_', ' ')"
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
