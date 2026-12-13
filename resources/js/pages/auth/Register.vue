<script setup lang="ts">
import { Form, Head } from '@inertiajs/vue3';
import { trans } from 'laravel-vue-i18n';
import PasswordInput from '@/components/PasswordInput.vue';
import TextLink from '@/components/TextLink.vue';
import { login } from '@/routes';
import { store } from '@/routes/register';

defineProps<{
    passwordRules: string;
}>();

defineOptions({
    layout: {
        title: trans('Create an account'),
        description: trans('Enter your details below to create your account.'),
    },
});
</script>

<template>
    <Head :title="$t('Register')" />

    <Form
        v-bind="store.form()"
        :reset-on-success="['password', 'password_confirmation']"
        class="flex flex-col gap-6"
        #default="{ errors, processing }"
    >
        <div class="space-y-5">
            <UFormField name="name" :label="$t('Name')" :error="errors.name">
                <UInput
                    id="name"
                    type="text"
                    required
                    autofocus
                    :tabindex="1"
                    autocomplete="name"
                    name="name"
                    :placeholder="$t('Full name')"
                    class="w-full"
                />
            </UFormField>

            <UFormField
                name="email"
                :label="$t('Email address')"
                :error="errors.email"
            >
                <UInput
                    id="email"
                    type="email"
                    required
                    :tabindex="2"
                    autocomplete="email"
                    name="email"
                    :placeholder="$t('email@example.com')"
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
                    required
                    :tabindex="3"
                    autocomplete="new-password"
                    name="password"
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
                    required
                    :tabindex="4"
                    autocomplete="new-password"
                    name="password_confirmation"
                    :placeholder="$t('Confirm password')"
                    :passwordrules="passwordRules"
                />
            </UFormField>

            <UButton
                type="submit"
                block
                :loading="processing"
                :disabled="processing"
                :tabindex="5"
                :label="$t('Create account')"
                data-test="register-user-button"
            />
        </div>

        <p class="text-center text-sm text-muted">
            {{ $t('Already have an account?') }}
            <TextLink :href="login()" :tabindex="6">
                {{ $t('Log in') }}
            </TextLink>
        </p>
    </Form>
</template>
