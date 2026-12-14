<script setup lang="ts">
import { Form, Head } from '@inertiajs/vue3';
import { trans } from 'laravel-vue-i18n';
import SecurityController from '@/actions/App/Http/Controllers/Settings/SecurityController';
import { edit } from '@/routes/security';
import Heading from '@/components/Heading.vue';
import ManagePasskeys, {
    type Props as ManagePasskeysProps,
} from '@/components/ManagePasskeys.vue';
import ManageTwoFactor, {
    type Props as ManageTwoFactorProps,
} from '@/components/ManageTwoFactor.vue';
import PasswordInput from '@/components/PasswordInput.vue';

// oxfmt-ignore
type Props = {
    passwordRules: string;
} & ManagePasskeysProps &
    ManageTwoFactorProps;

defineOptions({
    layout: {
        breadcrumbs: [
            {
                title: trans('Security settings'),
                href: edit(),
            },
        ],
    },
});

defineProps<Props>();
</script>

<template>
    <div class="space-y-12">
        <Head :title="$t('Security settings')" />

        <h1 class="sr-only">{{ $t('Security settings') }}</h1>

        <div class="space-y-6">
            <Heading
                variant="small"
                :title="$t('Update password')"
                :description="
                    $t(
                        'Ensure your account is using a long, random password to stay secure.',
                    )
                "
            />

            <Form
                v-bind="SecurityController.update.form()"
                :options="{ preserveScroll: true }"
                reset-on-success
                :reset-on-error="[
                    'password',
                    'password_confirmation',
                    'current_password',
                ]"
                #default="{ errors, processing }"
                class="space-y-6"
            >
                <UFormField
                    name="current_password"
                    :label="$t('Current password')"
                    :error="errors.current_password"
                >
                    <PasswordInput
                        id="current_password"
                        name="current_password"
                        autocomplete="current-password"
                        :placeholder="$t('Current password')"
                    />
                </UFormField>

                <UFormField
                    name="password"
                    :label="$t('New password')"
                    :error="errors.password"
                >
                    <PasswordInput
                        id="password"
                        name="password"
                        autocomplete="new-password"
                        :placeholder="$t('New password')"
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
                    :loading="processing"
                    :disabled="processing"
                    :label="$t('Save')"
                    data-test="update-password-button"
                />
            </Form>
        </div>

        <ManageTwoFactor
            :can-manage-two-factor="canManageTwoFactor"
            :requires-confirmation="requiresConfirmation"
            :two-factor-enabled="twoFactorEnabled"
        />

        <ManagePasskeys
            :can-manage-passkeys="canManagePasskeys"
            :passkeys="passkeys"
        />
    </div>
</template>
