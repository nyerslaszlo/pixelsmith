<script setup lang="ts">
import { computed, ref, watchEffect } from 'vue';
import { Form, Head, setLayoutProps } from '@inertiajs/vue3';
import { trans } from 'laravel-vue-i18n';
import { store } from '@/routes/two-factor/login';
import type { TwoFactorConfigContent } from '@/types';

const showRecoveryInput = ref(false);
const code = ref<string[]>([]);

const authConfigContent = computed<TwoFactorConfigContent>(() => {
    if (showRecoveryInput.value) {
        return {
            title: trans('Recovery code'),
            description: trans(
                'Please confirm access to your account by entering one of your emergency recovery codes.',
            ),
            buttonText: trans('Log in using an authentication code'),
        };
    }

    return {
        title: trans('Authentication code'),
        description: trans(
            'Enter the authentication code provided by your authenticator application.',
        ),
        buttonText: trans('Log in using a recovery code'),
    };
});

const handleToggleRecoveryMode = (clearErrors: () => void): void => {
    showRecoveryInput.value = !showRecoveryInput.value;
    clearErrors();
    code.value = [];
};

watchEffect(() => {
    setLayoutProps({
        title: authConfigContent.value.title,
        description: authConfigContent.value.description,
    });
});
</script>

<template>
    <div class="space-y-6">
        <Head :title="$t('Two-factor authentication')" />

        <Form
            v-if="!showRecoveryInput"
            v-bind="store.form()"
            reset-on-error
            @error="code = []"
            #default="{ errors, processing, clearErrors }"
            class="space-y-4"
        >
            <input type="hidden" name="code" :value="code.join('')" />
            <UFormField
                name="code"
                :error="errors.code"
                class="flex justify-center"
            >
                <UPinInput
                    v-model="code"
                    id="otp"
                    :length="6"
                    :disabled="processing"
                    otp
                    autofocus
                />
            </UFormField>
            <UButton
                type="submit"
                block
                :loading="processing"
                :disabled="processing || code.length < 6"
                :label="$t('Continue')"
            />
            <p class="text-center text-sm text-muted">
                {{ $t('Or you can') }}
                <UButton
                    type="button"
                    color="neutral"
                    variant="link"
                    :label="authConfigContent.buttonText"
                    @click="handleToggleRecoveryMode(clearErrors)"
                    class="px-1"
                />
            </p>
        </Form>

        <Form
            v-else
            v-bind="store.form()"
            reset-on-error
            #default="{ errors, processing, clearErrors }"
            class="space-y-4"
        >
            <UFormField
                name="recovery_code"
                :label="$t('Recovery code')"
                :error="errors.recovery_code"
            >
                <UInput
                    name="recovery_code"
                    type="text"
                    :placeholder="$t('Enter recovery code')"
                    autofocus
                    required
                    class="w-full"
                />
            </UFormField>
            <UButton
                type="submit"
                block
                :loading="processing"
                :disabled="processing"
                :label="$t('Continue')"
            />
            <p class="text-center text-sm text-muted">
                {{ $t('Or you can') }}
                <UButton
                    type="button"
                    color="neutral"
                    variant="link"
                    :label="authConfigContent.buttonText"
                    @click="handleToggleRecoveryMode(clearErrors)"
                    class="px-1"
                />
            </p>
        </Form>
    </div>
</template>
