<script setup lang="ts">
import { computed } from 'vue';
import { trans } from 'laravel-vue-i18n';
import { formatDate } from '@/lib/format';
import type { WebhookReceipt } from '@/types';

const props = defineProps<{
    receipts: WebhookReceipt[];
    unmatchedReceipts: WebhookReceipt[];
}>();

const sections = computed(() => {
    const groups = [
        {
            key: 'associated',
            title: trans('Webhook receipts'),
            receipts: props.receipts,
        },
    ];

    if (props.unmatchedReceipts.length) {
        groups.push({
            key: 'unmatched',
            title: trans('Unmatched webhook receipts'),
            receipts: props.unmatchedReceipts,
        });
    }

    return groups;
});

const receiptColor = (
    receipt: WebhookReceipt,
): 'success' | 'error' | 'warning' => {
    if (receipt.processing_state === 'processed') return 'success';
    if (['terminal_conflict', 'failed'].includes(receipt.processing_state))
        return 'error';

    return 'warning';
};
</script>

<template>
    <div class="space-y-6">
        <section
            v-for="section in sections"
            :key="section.key"
            class="space-y-4"
        >
            <h3 class="font-semibold text-highlighted">{{ section.title }}</h3>
            <ol v-if="section.receipts.length" class="space-y-4">
                <li
                    v-for="receipt in section.receipts"
                    :key="receipt.id"
                    class="space-y-3 rounded-lg border border-muted p-4"
                >
                    <div
                        class="flex flex-wrap items-center justify-between gap-2"
                    >
                        <span class="text-sm font-medium text-highlighted">{{
                            receipt.type
                        }}</span>
                        <UBadge
                            :color="receiptColor(receipt)"
                            variant="subtle"
                            :label="receipt.processing_state"
                        />
                    </div>
                    <p class="font-mono text-xs break-all text-muted">
                        {{ receipt.provider_event_id }}
                    </p>
                    <dl
                        class="grid gap-4 text-sm sm:grid-cols-2 xl:grid-cols-3"
                    >
                        <div>
                            <dt class="font-medium text-highlighted">
                                {{ $t('Delivery attempt') }}
                            </dt>
                            <dd class="mt-1 text-muted">
                                {{ receipt.delivery_attempt ?? '—' }}
                            </dd>
                        </div>
                        <div>
                            <dt class="font-medium text-highlighted">
                                {{ $t('Received') }}
                            </dt>
                            <dd class="mt-1 text-muted">
                                {{ formatDate(receipt.received_at) }}
                            </dd>
                        </div>
                        <div>
                            <dt class="font-medium text-highlighted">
                                {{ $t('Processed') }}
                            </dt>
                            <dd class="mt-1 text-muted">
                                {{ formatDate(receipt.processed_at) }}
                            </dd>
                        </div>
                    </dl>
                    <p
                        v-if="receipt.processing_error"
                        class="text-sm text-error"
                    >
                        {{ receipt.processing_error }}
                    </p>
                </li>
            </ol>
            <p v-else class="text-sm text-muted">
                {{ $t('No webhook receipts recorded.') }}
            </p>
        </section>
    </div>
</template>
