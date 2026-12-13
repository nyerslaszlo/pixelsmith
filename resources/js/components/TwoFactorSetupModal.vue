<script setup lang="ts">
import { Form } from '@inertiajs/vue3';
import { useClipboard } from '@vueuse/core';
import { computed, nextTick, ref, useTemplateRef, watch } from 'vue';
import { trans } from 'laravel-vue-i18n';
import AlertError from '@/components/AlertError.vue';
import { useAppearance } from '@/composables/useAppearance';
import { useTwoFactorAuth } from '@/composables/useTwoFactorAuth';
import { confirm } from '@/routes/two-factor';
import type { TwoFactorConfigContent } from '@/types';

type Props = {
    requiresConfirmation: boolean;
    twoFactorEnabled: boolean;
};

const { resolvedAppearance } = useAppearance();

const props = defineProps<Props>();
const isOpen = defineModel<boolean>('isOpen');

const { copy, copied } = useClipboard();
const { qrCodeSvg, manualSetupKey, clearSetupData, fetchSetupData, errors } =
    useTwoFactorAuth();

const showVerificationStep = ref(false);
const code = ref<string[]>([]);

const pinInputContainerRef = useTemplateRef('pinInputContainerRef');

const modalConfig = computed<TwoFactorConfigContent>(() => {
    if (props.twoFactorEnabled) {
        return {
            title: trans('Two-factor authentication enabled'),
            description: trans(
                'Two-factor authentication is now enabled. Scan the QR code or enter the setup key in your authenticator app.',
            ),
            buttonText: trans('Close'),
        };
    }

    if (showVerificationStep.value) {
        return {
            title: trans('Verify authentication code'),
            description: trans(
                'Enter the 6-digit code from your authenticator app.',
            ),
            buttonText: trans('Continue'),
        };
    }

    return {
        title: trans('Enable two-factor authentication'),
        description: trans(
            'To finish enabling two-factor authentication, scan the QR code or enter the setup key in your authenticator app.',
        ),
        buttonText: trans('Continue'),
    };
});

const handleModalNextStep = () => {
    if (props.requiresConfirmation) {
        showVerificationStep.value = true;

        nextTick(() => {
            pinInputContainerRef.value?.querySelector('input')?.focus();
        });

        return;
    }

    clearSetupData();
    isOpen.value = false;
};

const resetModalState = () => {
    if (props.twoFactorEnabled) {
        clearSetupData();
    }

    showVerificationStep.value = false;
    code.value = [];
};

watch(isOpen, async (open) => {
    if (!open) {
        resetModalState();

        return;
    }

    if (!qrCodeSvg.value) {
        await fetchSetupData();
    }
});
</script>

<template>
    <UModal
        v-model:open="isOpen"
        :title="modalConfig.title"
        :description="modalConfig.description"
        :ui="{ content: 'sm:max-w-md' }"
    >
        <template #body>
            <div class="flex w-full flex-col items-center gap-5">
                <div
                    class="flex size-12 items-center justify-center rounded-full bg-muted"
                >
                    <UIcon
                        name="i-lucide-scan-line"
                        class="size-6 text-highlighted"
                    />
                </div>

                <template v-if="!showVerificationStep">
                    <AlertError v-if="errors.length" :errors="errors" />
                    <template v-else>
                        <div
                            class="relative aspect-square w-full max-w-64 overflow-hidden rounded-lg border border-default bg-default"
                        >
                            <div
                                v-if="!qrCodeSvg"
                                class="absolute inset-0 flex items-center justify-center"
                            >
                                <UIcon
                                    name="i-lucide-loader-circle"
                                    class="size-6 animate-spin text-muted"
                                />
                            </div>
                            <div
                                v-else
                                class="size-full p-5"
                                v-html="qrCodeSvg"
                                :style="{
                                    filter:
                                        resolvedAppearance === 'dark'
                                            ? 'invert(1) brightness(1.5)'
                                            : undefined,
                                }"
                            />
                        </div>

                        <UButton
                            block
                            :label="modalConfig.buttonText"
                            @click="handleModalNextStep"
                        />

                        <USeparator
                            class="w-full"
                            :label="$t('Or, enter the code manually')"
                        />

                        <UInput
                            v-if="!manualSetupKey"
                            loading
                            disabled
                            :aria-label="$t('Setup key')"
                            class="w-full"
                        />
                        <UInput
                            v-else
                            :model-value="manualSetupKey"
                            readonly
                            :aria-label="$t('Setup key')"
                            class="w-full"
                        >
                            <template #trailing>
                                <UButton
                                    type="button"
                                    color="neutral"
                                    variant="ghost"
                                    size="xs"
                                    :icon="
                                        copied
                                            ? 'i-lucide-check'
                                            : 'i-lucide-copy'
                                    "
                                    :aria-label="
                                        $t(
                                            copied
                                                ? 'Setup key copied'
                                                : 'Copy setup key',
                                        )
                                    "
                                    @click="copy(manualSetupKey || '')"
                                />
                            </template>
                        </UInput>
                    </template>
                </template>

                <Form
                    v-else
                    v-bind="confirm.form()"
                    error-bag="confirmTwoFactorAuthentication"
                    reset-on-error
                    class="w-full space-y-4"
                    @finish="code = []"
                    @success="isOpen = false"
                    #default="{ errors: formErrors, processing }"
                >
                    <input type="hidden" name="code" :value="code.join('')" />
                    <div ref="pinInputContainerRef" class="w-full space-y-4">
                        <UFormField
                            name="code"
                            :error="formErrors.code"
                            class="flex justify-center"
                        >
                            <UPinInput
                                id="otp"
                                v-model="code"
                                :length="6"
                                :disabled="processing"
                                otp
                                autofocus
                            />
                        </UFormField>

                        <div class="flex gap-2">
                            <UButton
                                type="button"
                                color="neutral"
                                variant="outline"
                                class="flex-1"
                                :disabled="processing"
                                :label="$t('Back')"
                                @click="showVerificationStep = false"
                            />
                            <UButton
                                type="submit"
                                class="flex-1"
                                :loading="processing"
                                :disabled="processing || code.length < 6"
                                :label="$t('Confirm')"
                            />
                        </div>
                    </div>
                </Form>
            </div>
        </template>
    </UModal>
</template>
