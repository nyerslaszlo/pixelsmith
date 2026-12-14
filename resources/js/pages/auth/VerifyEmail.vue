<script setup lang="ts">
import { Form, Head } from '@inertiajs/vue3';
import { trans } from 'laravel-vue-i18n';
import { logout } from '@/routes';
import { send } from '@/routes/verification';
import TextLink from '@/components/TextLink.vue';

defineOptions({
    layout: {
        title: trans('Email verification'),
        description: trans(
            'Please verify your email address by clicking on the link we just emailed to you.',
        ),
    },
});

defineProps<{
    status?: string;
}>();
</script>

<template>
    <div class="contents">
        <Head :title="$t('Email verification')" />

        <UAlert
            v-if="status === 'verification-link-sent'"
            color="success"
            variant="soft"
            :title="
                $t(
                    'A new verification link has been sent to the email address you provided during registration.',
                )
            "
            class="mb-4"
        />

        <Form
            v-bind="send.form()"
            #default="{ processing }"
            class="space-y-6 text-center"
        >
            <UButton
                type="submit"
                color="neutral"
                variant="outline"
                :loading="processing"
                :disabled="processing"
                :label="$t('Resend verification email')"
            />

            <div>
                <TextLink :href="logout()" as="button" class="text-sm">
                    {{ $t('Log out') }}
                </TextLink>
            </div>
        </Form>
    </div>
</template>
