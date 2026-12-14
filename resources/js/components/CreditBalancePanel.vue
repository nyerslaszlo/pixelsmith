<script setup lang="ts">
import { computed, ref, watch } from 'vue';
import { router } from '@inertiajs/vue3';
import { trans } from 'laravel-vue-i18n';
import { displayUserAmount } from '@/lib/format';
import { store } from '@/routes/credit-purchases';
import type { CreditBalance, CreditPack } from '@/types';

const props = withDefaults(
    defineProps<{
        balance: CreditBalance;
        pack: CreditPack;
        compact?: boolean;
    }>(),
    {
        compact: false,
    },
);

const isOpen = ref(false);
const isSubmitting = ref(false);
const purchaseUuid = ref('');
const purchaseError = ref('');

const containerClass = computed(() =>
    props.compact
        ? 'flex items-center justify-between gap-3 rounded-lg border border-muted bg-elevated/40 p-3'
        : 'mt-6 flex flex-col gap-5 rounded-xl border border-muted bg-elevated/30 p-5 sm:flex-row sm:items-end sm:justify-between sm:p-6',
);
const amountClass = computed(() =>
    props.compact
        ? 'mt-1 text-2xl font-semibold tracking-tight text-highlighted tabular-nums'
        : 'mt-2 text-4xl font-semibold tracking-[-0.035em] text-highlighted tabular-nums',
);

const handlePurchase = (): void => {
    if (isSubmitting.value) return;

    purchaseError.value = '';
    router.post(
        store.url(),
        { idempotency_uuid: purchaseUuid.value },
        {
            preserveScroll: true,
            onStart: () => {
                isSubmitting.value = true;
            },
            onSuccess: () => {
                isOpen.value = false;
                emit('purchased');
            },
            onError: (errors) => {
                purchaseError.value =
                    errors.idempotency_uuid ??
                    trans(
                        'The purchase could not be confirmed. Your balance has not changed; please try again.',
                    );
            },
            onFinish: () => {
                isSubmitting.value = false;
            },
        },
    );
};

watch(isOpen, (open: boolean) => {
    if (!open) return;

    purchaseUuid.value = crypto.randomUUID();
    purchaseError.value = '';
});

const emit = defineEmits<{
    purchased: [];
}>();
</script>

<template>
    <section aria-labelledby="credit-balance-heading" :class="containerClass">
        <div>
            <div class="flex items-baseline gap-3">
                <h2
                    id="credit-balance-heading"
                    class="text-sm font-medium whitespace-nowrap text-muted"
                >
                    {{ $t('Available credits') }}
                </h2>
                <span
                    v-if="!compact"
                    aria-hidden="true"
                    class="h-px w-6 bg-muted"
                ></span>
            </div>
            <p aria-live="polite" :class="amountClass">
                <data :value="balance.available"
                    >${{ displayUserAmount(balance.available) }}</data
                >
            </p>
            <p
                v-if="balance.reserved !== '0.000000000'"
                class="mt-2 text-xs font-medium text-default tabular-nums"
            >
                {{
                    $t(':amount reserved for active generations', {
                        amount: `$${displayUserAmount(balance.reserved)}`,
                    })
                }}
            </p>
        </div>
        <div class="flex flex-col items-start gap-3 sm:items-end">
            <UModal
                v-model:open="isOpen"
                :title="$t('Confirm credit purchase')"
                :description="
                    $t(
                        'Review the credit pack before adding it to your balance. No payment will be taken.',
                    )
                "
                :dismissible="!isSubmitting"
                :close="!isSubmitting"
            >
                <UButton
                    icon="i-lucide-plus"
                    :label="$t('Buy credits')"
                    :size="compact ? 'sm' : 'md'"
                    :class="compact ? 'w-auto' : 'w-full sm:w-auto'"
                />
                <template #body>
                    <div class="space-y-4">
                        <dl
                            class="flex items-center justify-between gap-4 rounded-lg border border-muted p-4"
                        >
                            <div>
                                <dt
                                    class="text-sm font-medium text-highlighted"
                                >
                                    {{ pack.name }}
                                </dt>
                                <dd class="mt-1 text-xs text-muted">
                                    {{ $t('One simulated credit pack') }}
                                </dd>
                            </div>
                            <dd
                                class="text-xl font-semibold text-highlighted tabular-nums"
                            >
                                ${{ displayUserAmount(pack.amount) }}
                            </dd>
                        </dl>
                        <p class="text-sm leading-6 text-muted">
                            {{
                                $t(
                                    'Confirming immediately adds these credits. No card, billing address or payment-provider details are needed.',
                                )
                            }}
                        </p>
                        <UAlert
                            v-if="purchaseError"
                            color="error"
                            variant="soft"
                            icon="i-lucide-circle-alert"
                            :title="$t('Purchase not added')"
                            :description="purchaseError"
                        />
                    </div>
                </template>
                <template #footer>
                    <div
                        class="flex w-full flex-col-reverse gap-2 sm:flex-row sm:justify-end"
                    >
                        <UButton
                            color="neutral"
                            variant="outline"
                            :label="$t('Cancel')"
                            :disabled="isSubmitting"
                            @click="isOpen = false"
                            class="w-full sm:w-auto"
                        />
                        <UButton
                            icon="i-lucide-check"
                            :loading="isSubmitting"
                            :label="
                                $t('Add :amount credits', {
                                    amount: `$${displayUserAmount(pack.amount)}`,
                                })
                            "
                            @click="handlePurchase"
                            class="w-full sm:w-auto"
                        />
                    </div>
                </template>
            </UModal>
            <p
                v-if="!compact"
                class="max-w-xs text-xs leading-5 text-muted sm:text-right"
            >
                {{
                    $t('Simulated US dollars. Purchases are not real payments.')
                }}
            </p>
        </div>
    </section>
</template>
