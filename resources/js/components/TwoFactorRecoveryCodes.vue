<script setup lang="ts">
import { nextTick, onMounted, ref, useTemplateRef } from 'vue';
import { Form } from '@inertiajs/vue3';
import { useTwoFactorAuth } from '@/composables/useTwoFactorAuth';
import { regenerateRecoveryCodes } from '@/routes/two-factor';
import AlertError from '@/components/AlertError.vue';

const { recoveryCodesList, fetchRecoveryCodes, errors } = useTwoFactorAuth();
const recoveryCodeSectionRef = useTemplateRef('recovery-code-section-ref');

const isRecoveryCodesVisible = ref(false);

const handleToggleRecoveryCodesVisibility = async (): Promise<void> => {
    if (!isRecoveryCodesVisible.value && !recoveryCodesList.value.length) {
        await fetchRecoveryCodes();
    }

    isRecoveryCodesVisible.value = !isRecoveryCodesVisible.value;

    if (isRecoveryCodesVisible.value) {
        await nextTick();
        recoveryCodeSectionRef.value?.scrollIntoView({ behavior: 'smooth' });
    }
};

onMounted(async () => {
    if (!recoveryCodesList.value.length) {
        await fetchRecoveryCodes();
    }
});
</script>

<template>
    <UCard class="w-full">
        <template #header>
            <div class="space-y-2">
                <h3
                    class="flex items-center gap-2 font-medium text-highlighted"
                >
                    <UIcon name="i-lucide-lock-keyhole" class="size-4" />
                    {{ $t('2FA recovery codes') }}
                </h3>
                <p class="text-sm text-muted">
                    {{
                        $t(
                            'Recovery codes let you regain access if you lose your 2FA device. Store them in a secure password manager.',
                        )
                    }}
                </p>
            </div>
        </template>

        <div class="space-y-4">
            <div
                class="flex flex-col gap-3 sm:flex-row sm:items-center sm:justify-between"
            >
                <UButton
                    color="neutral"
                    variant="outline"
                    :icon="
                        isRecoveryCodesVisible
                            ? 'i-lucide-eye-off'
                            : 'i-lucide-eye'
                    "
                    :label="
                        $t(
                            isRecoveryCodesVisible
                                ? 'Hide recovery codes'
                                : 'View recovery codes',
                        )
                    "
                    @click="handleToggleRecoveryCodesVisibility"
                />

                <Form
                    v-if="isRecoveryCodesVisible && recoveryCodesList.length"
                    v-bind="regenerateRecoveryCodes.form()"
                    :options="{ preserveScroll: true }"
                    @success="fetchRecoveryCodes"
                    #default="{ processing }"
                >
                    <UButton
                        type="submit"
                        color="neutral"
                        variant="outline"
                        icon="i-lucide-refresh-cw"
                        :loading="processing"
                        :disabled="processing"
                        :label="$t('Regenerate codes')"
                    />
                </Form>
            </div>

            <div v-show="isRecoveryCodesVisible" class="space-y-3">
                <AlertError v-if="errors.length" :errors="errors" />
                <template v-else>
                    <div
                        ref="recovery-code-section-ref"
                        class="grid gap-2 rounded-lg bg-muted p-4 font-mono text-sm text-default"
                    >
                        <USkeleton
                            v-for="n in recoveryCodesList.length ? 0 : 8"
                            :key="n"
                            class="h-4"
                        />
                        <code
                            v-for="code in recoveryCodesList"
                            :key="code"
                            class="select-all"
                        >
                            {{ code }}
                        </code>
                    </div>
                    <p class="text-xs text-muted">
                        {{
                            $t(
                                'Each recovery code can be used once to access your account and will be removed after use. If you need more, use Regenerate codes above.',
                            )
                        }}
                    </p>
                </template>
            </div>
        </div>
    </UCard>
</template>
