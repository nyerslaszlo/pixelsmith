<script setup lang="ts">
import { Form, Head } from '@inertiajs/vue3';
import { trans } from 'laravel-vue-i18n';
import {
    index as confirmOptions,
    store as confirmStore,
} from '@/actions/Laravel/Passkeys/Http/Controllers/PasskeyConfirmationController';
import { store } from '@/routes/password/confirm';
import PasskeyVerify from '@/components/PasskeyVerify.vue';
import PasswordInput from '@/components/PasswordInput.vue';

defineOptions({
    layout: {
        title: trans('Confirm password'),
        description: trans(
            'This is a secure area of the application. Please confirm your password before continuing.',
        ),
    },
});
</script>

<template>
    <div class="contents">
        <Head :title="$t('Confirm password')" />

        <PasskeyVerify
            :routes="{
                options: confirmOptions(),
                submit: confirmStore(),
            }"
            :label="$t('Confirm with passkey')"
            :loading-label="$t('Confirming...')"
            :separator="$t('Or confirm with password')"
        />

        <Form
            v-bind="store.form()"
            reset-on-success
            #default="{ errors, processing }"
            class="space-y-6"
        >
            <UFormField
                name="password"
                :label="$t('Password')"
                :error="errors.password"
            >
                <PasswordInput
                    id="password"
                    name="password"
                    required
                    autocomplete="current-password"
                    autofocus
                />
            </UFormField>

            <UButton
                type="submit"
                block
                :loading="processing"
                :disabled="processing"
                :label="$t('Confirm password')"
                data-test="confirm-password-button"
            />
        </Form>
    </div>
</template>
