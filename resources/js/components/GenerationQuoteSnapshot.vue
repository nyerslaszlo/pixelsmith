<script setup lang="ts">
import { trans } from 'laravel-vue-i18n';
import { computed } from 'vue';
import { displayDecimal } from '@/lib/format';
import type { Generation } from '@/types';

const props = defineProps<{
    quote: Generation['quote'];
}>();

const estimates = computed(() => [
    {
        key: 'minimum',
        label: trans('Minimum'),
        value: props.quote.estimates.minimum,
    },
    {
        key: 'nominal',
        label: trans('Nominal'),
        value: props.quote.estimates.nominal,
    },
    {
        key: 'maximum',
        label: trans('Maximum'),
        value: props.quote.estimates.maximum,
    },
]);
</script>

<template>
    <UCard>
        <div class="space-y-5">
            <div>
                <h2 class="font-semibold text-highlighted">
                    {{ $t('Quote snapshot') }}
                </h2>
                <p class="mt-1 text-sm text-muted">
                    {{
                        $t('Includes a global markup of :markup%.', {
                            markup: displayDecimal(quote.markup_percentage),
                        })
                    }}
                </p>
            </div>
            <dl class="divide-y divide-muted">
                <div
                    v-for="estimate in estimates"
                    :key="estimate.key"
                    class="grid grid-cols-[1fr_auto] gap-4 py-3 first:pt-0 last:pb-0"
                >
                    <dt class="text-sm text-muted">{{ estimate.label }}</dt>
                    <dd
                        class="text-right font-mono font-semibold text-highlighted tabular-nums"
                    >
                        ${{ displayDecimal(estimate.value.user_charge) }}
                    </dd>
                </div>
            </dl>
        </div>
    </UCard>
</template>
