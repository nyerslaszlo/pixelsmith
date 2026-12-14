<script setup lang="ts">
import { router } from '@inertiajs/vue3';
import { trans } from 'laravel-vue-i18n';
import { ref, watch } from 'vue';
import { displayUserAmount } from '@/lib/format';
import { store } from '@/routes/credit-purchases';
import type { CreditBalance, CreditPack } from '@/types';

defineProps<{
    balance: CreditBalance;
    pack: CreditPack;
}>();

const emit = defineEmits<{
    purchased: [];
}>();

const isOpen = ref(false);
const submitting = ref(false);
const purchaseUuid = ref('');
const purchaseError = ref('');

watch(isOpen, (open) => {
    if (!open) {
        return;
    }

    purchaseUuid.value = crypto.randomUUID();
    purchaseError.value = '';
});

function purchaseCredits(): void {
    if (submitting.value) {
        return;
    }

    purchaseError.value = '';
    router.post(
        store.url(),
        { idempotency_uuid: purchaseUuid.value },
        {
            preserveScroll: true,
            onStart: () => {
                submitting.value = true;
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
                submitting.value = false;
            },
        },
    );
}
</script>

<template>
    <section
        aria-labelledby="credit-balance-heading"
        class="credit-editorial mt-6 flex flex-col gap-5 rounded-xl border border-muted bg-elevated/30 p-5 sm:flex-row sm:items-end sm:justify-between sm:p-6"
    >
        <div>
            <div class="flex items-baseline gap-3">
                <h2
                    id="credit-balance-heading"
                    class="text-sm font-medium text-muted"
                >
                    {{ $t('Available credits') }}
                </h2>
                <span class="h-px w-6 bg-muted" aria-hidden="true"></span>
            </div>
            <p
                aria-live="polite"
                class="mt-2 text-4xl font-semibold tracking-[-0.035em] text-highlighted tabular-nums"
            >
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
                :dismissible="!submitting"
                :close="!submitting"
            >
                <UButton
                    icon="i-lucide-plus"
                    :label="$t('Buy credits')"
                    class="w-full sm:w-auto"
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
                            :disabled="submitting"
                            class="w-full sm:w-auto"
                            @click="isOpen = false"
                        />
                        <UButton
                            icon="i-lucide-check"
                            :loading="submitting"
                            :label="
                                $t('Add :amount credits', {
                                    amount: `$${displayUserAmount(pack.amount)}`,
                                })
                            "
                            class="w-full sm:w-auto"
                            @click="purchaseCredits"
                        />
                    </div>
                </template>
            </UModal>
            <p class="max-w-xs text-xs leading-5 text-muted sm:text-right">
                {{
                    $t('Simulated US dollars. Purchases are not real payments.')
                }}
            </p>
        </div>
    </section>
</template>
