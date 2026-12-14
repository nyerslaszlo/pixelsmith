<script setup lang="ts">
import { router } from '@inertiajs/vue3';
import { destroy } from '@/actions/Laravel/Passkeys/Http/Controllers/PasskeyRegistrationController';
import type { Passkey } from '@/types/auth';
import Heading from '@/components/Heading.vue';
import PasskeyItem from '@/components/PasskeyItem.vue';
import PasskeyRegister from '@/components/PasskeyRegister.vue';

export type Props = {
    canManagePasskeys?: boolean;
    passkeys?: Passkey[];
};

withDefaults(defineProps<Props>(), {
    canManagePasskeys: false,
    passkeys: () => [],
});

const handleDelete = (id: number, onError: () => void): void => {
    router.delete(destroy.url(id), {
        preserveScroll: true,
        onError,
    });
};

const handleRegisterSuccess = (): void => {
    router.reload();
};
</script>

<template>
    <div v-if="canManagePasskeys" class="space-y-6">
        <Heading
            variant="small"
            :title="$t('Passkeys')"
            :description="$t('Manage your passkeys for passwordless sign-in.')"
        />

        <div class="divide-y divide-muted rounded-lg border border-default">
            <template v-if="passkeys.length">
                <PasskeyItem
                    v-for="passkey in passkeys"
                    :key="passkey.id"
                    :passkey="passkey"
                    @remove="handleDelete"
                />
            </template>

            <div v-else class="px-6 py-8 text-center">
                <div
                    class="mx-auto mb-4 flex size-12 items-center justify-center rounded-xl bg-muted"
                >
                    <UIcon
                        name="i-lucide-key-round"
                        class="size-6 text-muted"
                    />
                </div>
                <p class="font-medium text-default">
                    {{ $t('No passkeys yet') }}
                </p>
                <p class="mt-1 text-sm text-muted">
                    {{ $t('Add a passkey to sign in without a password.') }}
                </p>
            </div>
        </div>

        <PasskeyRegister @success="handleRegisterSuccess" />
    </div>
</template>
