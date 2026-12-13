<script setup lang="ts">
import { Form, Head } from '@inertiajs/vue3';
import { ref } from 'vue';
import { trans } from 'laravel-vue-i18n';
import PasswordInput from '@/components/PasswordInput.vue';
import { update } from '@/routes/password';

defineOptions({
    layout: {
        title: trans('Reset password'),
        description: trans('Please enter your new password below.'),
    },
});

const props = defineProps<{
    token: string;
    email: string;
    passwordRules: string;
}>();

const inputEmail = ref(props.email);
</script>

<template>
    <Head :title="$t('Reset password')" />

    <Form
        v-bind="update.form()"
        :transform="(data) => ({ ...data, token, email })"
        :reset-on-success="['password', 'password_confirmation']"
        #default="{ errors, processing }"
    >
        <div class="space-y-5">
            <UFormField name="email" :label="$t('Email')" :error="errors.email">
                <UInput
                    id="email"
                    v-model="inputEmail"
                    type="email"
                    name="email"
                    autocomplete="email"
                    readonly
                    class="w-full"
                />
            </UFormField>

            <UFormField
                name="password"
                :label="$t('Password')"
                :error="errors.password"
            >
                <PasswordInput
                    id="password"
                    name="password"
                    autocomplete="new-password"
                    autofocus
                    :placeholder="$t('Password')"
                    :passwordrules="passwordRules"
                />
            </UFormField>

            <UFormField
                name="password_confirmation"
                :label="$t('Confirm password')"
                :error="errors.password_confirmation"
            >
                <PasswordInput
                    id="password_confirmation"
                    name="password_confirmation"
                    autocomplete="new-password"
                    :placeholder="$t('Confirm password')"
                    :passwordrules="passwordRules"
                />
            </UFormField>

            <UButton
                type="submit"
                block
                :loading="processing"
                :disabled="processing"
                :label="$t('Reset password')"
                data-test="reset-password-button"
            />
        </div>
    </Form>
</template>
