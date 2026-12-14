<script setup lang="ts">
import { Form, Head } from '@inertiajs/vue3';
import { trans } from 'laravel-vue-i18n';
import { login } from '@/routes';
import { email } from '@/routes/password';
import TextLink from '@/components/TextLink.vue';

defineOptions({
    layout: {
        title: trans('Forgot password'),
        description: trans(
            'Enter your email to receive a password reset link.',
        ),
    },
});

defineProps<{
    status?: string;
}>();
</script>

<template>
    <div class="contents">
        <Head :title="$t('Forgot password')" />

        <UAlert
            v-if="status"
            color="success"
            variant="soft"
            :title="$t(status)"
            class="mb-4"
        />

        <div class="space-y-6">
            <Form
                v-bind="email.form()"
                #default="{ errors, processing }"
                class="space-y-6"
            >
                <UFormField
                    name="email"
                    :label="$t('Email address')"
                    :error="errors.email"
                >
                    <UInput
                        id="email"
                        type="email"
                        name="email"
                        autocomplete="email"
                        autofocus
                        :placeholder="$t('email@example.com')"
                        class="w-full"
                    />
                </UFormField>

                <UButton
                    type="submit"
                    block
                    :loading="processing"
                    :disabled="processing"
                    :label="$t('Email password reset link')"
                    data-test="email-password-reset-link-button"
                />
            </Form>

            <p class="text-center text-sm text-muted">
                {{ $t('Or, return to') }}
                <TextLink :href="login()">{{ $t('log in') }}</TextLink>
            </p>
        </div>
    </div>
</template>
