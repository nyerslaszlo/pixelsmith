<script setup lang="ts">
import { ref } from 'vue';
import { usePasskeyRegister } from '@laravel/passkeys/vue';

const getDefaultPasskeyName = (): string => {
    const userAgent = navigator.userAgent;

    const browser = [
        { pattern: /Edg|Edge/, name: 'Edge' },
        { pattern: /OPR|Opera|OPiOS/, name: 'Opera' },
        { pattern: /Firefox|FxiOS/, name: 'Firefox' },
        { pattern: /Chrome|CriOS/, name: 'Chrome' },
        { pattern: /Safari/, name: 'Safari' },
    ].find(({ pattern }) => pattern.test(userAgent))?.name;

    const os = [
        { pattern: /iPhone/, name: 'iPhone' },
        { pattern: /iPad|Macintosh(?=.*Mobile)/, name: 'iPad' },
        { pattern: /Android/, name: 'Android' },
        { pattern: /Mac/, name: 'Mac' },
        { pattern: /Windows/, name: 'Windows' },
    ].find(({ pattern }) => pattern.test(userAgent))?.name;

    return [browser, os].filter(Boolean).join(' on ') || '';
};

const { register, isLoading, error, isSupported } = usePasskeyRegister({
    onSuccess: () => {
        name.value = '';
        showForm.value = false;
        emit('success');
    },
});

const showForm = ref(false);
const name = ref<string>(getDefaultPasskeyName());

const handleSubmit = async (): Promise<void> => {
    if (!name.value.trim()) {
        return;
    }

    await register(name.value);
};

const handleCancel = (): void => {
    showForm.value = false;
    name.value = '';
};

const emit = defineEmits<{
    success: [];
}>();
</script>

<template>
    <div class="contents">
        <UAlert
            v-if="!isSupported"
            color="warning"
            variant="soft"
            :title="$t('Passkeys are not supported in this browser.')"
        />

        <UButton
            v-else-if="!showForm"
            color="neutral"
            variant="outline"
            icon="i-lucide-plus"
            :label="$t('Add passkey')"
            @click="showForm = true"
        />

        <form
            v-else
            @submit.prevent="handleSubmit"
            class="space-y-4 rounded-lg border border-default bg-muted/50 p-4"
        >
            <UFormField
                name="name"
                :label="$t('Passkey name')"
                :description="
                    $t('A name helps you identify this passkey later.')
                "
                :error="error ?? undefined"
            >
                <UInput
                    v-model="name"
                    id="passkey-name"
                    type="text"
                    :placeholder="$t('e.g., MacBook Pro, iPhone')"
                    autofocus
                    class="w-full"
                />
            </UFormField>

            <div class="flex flex-wrap gap-2">
                <UButton
                    type="submit"
                    :loading="isLoading"
                    :disabled="isLoading || !name.trim()"
                    :label="
                        $t(isLoading ? 'Registering...' : 'Register passkey')
                    "
                />
                <UButton
                    type="button"
                    color="neutral"
                    variant="ghost"
                    :label="$t('Cancel')"
                    @click="handleCancel"
                />
            </div>
        </form>
    </div>
</template>
