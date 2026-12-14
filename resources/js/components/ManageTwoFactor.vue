<script setup lang="ts">
import { onUnmounted, ref } from 'vue';
import { Form } from '@inertiajs/vue3';
import { useTwoFactorAuth } from '@/composables/useTwoFactorAuth';
import { disable, enable } from '@/routes/two-factor';
import Heading from '@/components/Heading.vue';
import TwoFactorRecoveryCodes from '@/components/TwoFactorRecoveryCodes.vue';
import TwoFactorSetupModal from '@/components/TwoFactorSetupModal.vue';

export type Props = {
    canManageTwoFactor?: boolean;
    requiresConfirmation?: boolean;
    twoFactorEnabled?: boolean;
};

withDefaults(defineProps<Props>(), {
    canManageTwoFactor: false,
    requiresConfirmation: false,
    twoFactorEnabled: false,
});

const { hasSetupData, clearTwoFactorAuthData } = useTwoFactorAuth();
const showSetupModal = ref(false);

onUnmounted(() => clearTwoFactorAuthData());
</script>

<template>
    <div v-if="canManageTwoFactor" class="space-y-6">
        <Heading
            variant="small"
            :title="$t('Two-factor authentication')"
            :description="$t('Manage your two-factor authentication settings.')"
        />

        <div v-if="!twoFactorEnabled" class="space-y-4">
            <p class="text-sm text-muted">
                {{
                    $t(
                        'When you enable two-factor authentication, you will be prompted for a secure pin during login. This pin can be retrieved from a TOTP-supported application on your phone.',
                    )
                }}
            </p>

            <UButton
                v-if="hasSetupData"
                icon="i-lucide-shield-check"
                :label="$t('Continue setup')"
                @click="showSetupModal = true"
            />
            <Form
                v-else
                v-bind="enable.form()"
                @success="showSetupModal = true"
                #default="{ processing }"
            >
                <UButton
                    type="submit"
                    icon="i-lucide-shield-check"
                    :loading="processing"
                    :disabled="processing"
                    :label="$t('Enable 2FA')"
                />
            </Form>
        </div>

        <div v-else class="space-y-4">
            <p class="text-sm text-muted">
                {{
                    $t(
                        'You will be prompted for a secure, random pin during login, which you can retrieve from the TOTP-supported application on your phone.',
                    )
                }}
            </p>

            <Form v-bind="disable.form()" #default="{ processing }">
                <UButton
                    type="submit"
                    color="error"
                    variant="soft"
                    :loading="processing"
                    :disabled="processing"
                    :label="$t('Disable 2FA')"
                />
            </Form>

            <TwoFactorRecoveryCodes />
        </div>

        <TwoFactorSetupModal
            v-model:is-open="showSetupModal"
            :requires-confirmation="requiresConfirmation"
            :two-factor-enabled="twoFactorEnabled"
        />
    </div>
</template>
