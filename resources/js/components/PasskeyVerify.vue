<script setup lang="ts">
import type { UrlMethodPair } from '@inertiajs/core';
import { router } from '@inertiajs/vue3';
import { usePasskeyVerify } from '@laravel/passkeys/vue';
import InputError from '@/components/InputError.vue';
import { dashboard } from '@/routes';

type Props = {
    routes?: {
        options: UrlMethodPair;
        submit: UrlMethodPair;
    };
    label?: string;
    loadingLabel?: string;
    separator?: string;
};

const props = defineProps<Props>();

const { verify, isLoading, error, isSupported } = usePasskeyVerify({
    ...(props.routes
        ? {
              routes: {
                  options: props.routes.options.url,
                  submit: props.routes.submit.url,
              },
          }
        : {}),
    onSuccess: (response) => {
        router.visit(response.redirect ?? dashboard().url);
    },
});
</script>

<template>
    <div v-if="isSupported">
        <div class="space-y-2">
            <UButton
                type="button"
                color="neutral"
                variant="outline"
                block
                icon="i-lucide-key-round"
                :loading="isLoading"
                :disabled="isLoading"
                :label="
                    $t(
                        isLoading
                            ? (props.loadingLabel ?? 'Authenticating...')
                            : (props.label ?? 'Sign in with a passkey'),
                    )
                "
                @click="verify"
            />
            <InputError v-if="error" :message="error" class="text-center" />
        </div>

        <USeparator
            class="my-6"
            :label="$t(props.separator ?? 'Or continue with email')"
        />
    </div>
</template>
