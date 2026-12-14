<script setup lang="ts">
import { Form, Head } from '@inertiajs/vue3';
import { trans } from 'laravel-vue-i18n';
import { store } from '@/routes/login';
import { request } from '@/routes/password';
import PasskeyVerify from '@/components/PasskeyVerify.vue';
import PasswordInput from '@/components/PasswordInput.vue';
import TextLink from '@/components/TextLink.vue';

defineOptions({
    layout: {
        title: trans('Log in to your account'),
        description: trans('Enter your email and password below to log in.'),
    },
});

defineProps<{
    status?: string;
    canResetPassword: boolean;
}>();
</script>

<template>
    <div class="contents">
        <Head :title="$t('Log in')" />

        <UAlert
            v-if="status"
            color="success"
            variant="soft"
            :title="$t(status)"
            class="mb-4"
        />

        <PasskeyVerify />

        <Form
            v-bind="store.form()"
            :reset-on-success="['password']"
            #default="{ errors, processing }"
            class="flex flex-col gap-6"
        >
            <div class="space-y-5">
                <UFormField
                    name="email"
                    :label="$t('Email address')"
                    :error="errors.email"
                >
                    <UInput
                        id="email"
                        type="email"
                        name="email"
                        required
                        autofocus
                        :tabindex="1"
                        autocomplete="email"
                        :placeholder="$t('email@example.com')"
                        class="w-full"
                    />
                </UFormField>

                <UFormField
                    name="password"
                    :label="$t('Password')"
                    :error="errors.password"
                >
                    <template v-if="canResetPassword" #hint>
                        <TextLink
                            :href="request()"
                            :tabindex="5"
                            class="text-sm"
                        >
                            {{ $t('Forgot your password?') }}
                        </TextLink>
                    </template>
                    <PasswordInput
                        id="password"
                        name="password"
                        required
                        :tabindex="2"
                        autocomplete="current-password"
                        :placeholder="$t('Password')"
                    />
                </UFormField>

                <UCheckbox
                    id="remember"
                    name="remember"
                    :label="$t('Remember me')"
                    :tabindex="3"
                />

                <UButton
                    type="submit"
                    block
                    :loading="processing"
                    :disabled="processing"
                    :tabindex="4"
                    :label="$t('Log in')"
                    data-test="login-button"
                />
            </div>
        </Form>
    </div>
</template>
