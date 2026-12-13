<script setup lang="ts">
import { usePasskeyRegister } from '@laravel/passkeys/vue';
import { ref } from 'vue';

const emit = defineEmits<{
    success: [];
}>();

const getDefaultPasskeyName = () => {
    const ua = navigator.userAgent;

    const browser = [
        { pattern: /Edg|Edge/, name: 'Edge' },
        { pattern: /OPR|Opera|OPiOS/, name: 'Opera' },
        { pattern: /Firefox|FxiOS/, name: 'Firefox' },
        { pattern: /Chrome|CriOS/, name: 'Chrome' },
        { pattern: /Safari/, name: 'Safari' },
    ].find(({ pattern }) => pattern.test(ua))?.name;

    const os = [
        { pattern: /iPhone/, name: 'iPhone' },
        { pattern: /iPad|Macintosh(?=.*Mobile)/, name: 'iPad' },
        { pattern: /Android/, name: 'Android' },
        { pattern: /Mac/, name: 'Mac' },
        { pattern: /Windows/, name: 'Windows' },
    ].find(({ pattern }) => pattern.test(ua))?.name;

    return [browser, os].filter(Boolean).join(' on ') || '';
};

const name = ref(getDefaultPasskeyName());
const showForm = ref(false);

const { register, isLoading, error, isSupported } = usePasskeyRegister({
    onSuccess: () => {
        name.value = '';
        showForm.value = false;
        emit('success');
    },
});

const handleSubmit = async () => {
    if (!name.value.trim()) {
        return;
    }

    await register(name.value);
};

const handleCancel = () => {
    showForm.value = false;
    name.value = '';
};
</script>

<template>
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
        class="space-y-4 rounded-lg border border-default bg-muted/50 p-4"
        @submit.prevent="handleSubmit"
    >
        <UFormField
            name="name"
            :label="$t('Passkey name')"
            :description="$t('A name helps you identify this passkey later.')"
            :error="error"
        >
            <UInput
                id="passkey-name"
                v-model="name"
                type="text"
                :placeholder="$t('e.g., MacBook Pro, iPhone')"
                class="w-full"
                autofocus
            />
        </UFormField>

        <div class="flex flex-wrap gap-2">
            <UButton
                type="submit"
                :loading="isLoading"
                :disabled="isLoading || !name.trim()"
                :label="$t(isLoading ? 'Registering...' : 'Register passkey')"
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
</template>
