<script setup lang="ts">
import { router } from '@inertiajs/vue3';
import { trans } from 'laravel-vue-i18n';
import { ref, watch } from 'vue';
import { displayDecimal } from '@/lib/format';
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
        class="flex flex-col gap-5 rounded-lg border border-muted bg-elevated/40 p-5 sm:flex-row sm:items-center sm:justify-between"
    >
        <div class="space-y-2">
            <h2
                id="credit-balance-heading"
                class="text-sm font-semibold text-highlighted"
            >
                {{ $t('Available credits') }}
            </h2>
            <p
                aria-live="polite"
                class="text-2xl font-semibold tracking-tight text-highlighted tabular-nums"
            >
                <data :value="balance.available"
                    >${{ displayDecimal(balance.available) }}</data
                >
            </p>
            <p
                v-if="balance.reserved !== '0.000000000'"
                class="text-sm font-medium text-default tabular-nums"
            >
                {{
                    $t(':amount reserved for active generations', {
                        amount: `$${displayDecimal(balance.reserved)}`,
                    })
                }}
            </p>
            <p class="max-w-prose text-xs leading-5 text-muted">
                {{
                    $t(
                        'Credits are simulated US dollars used for image generations. Purchases are not real payments.',
                    )
                }}
            </p>
        </div>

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
                            <dt class="text-sm font-medium text-highlighted">
                                {{ pack.name }}
                            </dt>
                            <dd class="mt-1 text-xs text-muted">
                                {{ $t('One simulated credit pack') }}
                            </dd>
                        </div>
                        <dd
                            class="text-xl font-semibold text-highlighted tabular-nums"
                        >
                            ${{ displayDecimal(pack.amount) }}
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
                                amount: `$${displayDecimal(pack.amount)}`,
                            })
                        "
                        class="w-full sm:w-auto"
                        @click="purchaseCredits"
                    />
                </div>
            </template>
        </UModal>
    </section>
</template>
