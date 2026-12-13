<script setup lang="ts">
import { Form, Head } from '@inertiajs/vue3';
import { trans } from 'laravel-vue-i18n';
import {
    index as confirmOptions,
    store as confirmStore,
} from '@/actions/Laravel/Passkeys/Http/Controllers/PasskeyConfirmationController';
import PasskeyVerify from '@/components/PasskeyVerify.vue';
import PasswordInput from '@/components/PasswordInput.vue';
import { store } from '@/routes/password/confirm';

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
    <Head :title="$t('Confirm password')" />

    <PasskeyVerify
        :routes="{
            options: confirmOptions(),
            submit: confirmStore(),
        }"
        label="Confirm with passkey"
        loading-label="Confirming..."
        separator="Or confirm with password"
    />

    <Form
        v-bind="store.form()"
        reset-on-success
        class="space-y-6"
        #default="{ errors, processing }"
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
</template>
