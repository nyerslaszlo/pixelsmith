<script setup lang="ts">
import { ref, useTemplateRef } from 'vue';
import type { HTMLAttributes } from 'vue';

const props = defineProps<{
    class?: HTMLAttributes['class'];
    autofocus?: boolean;
}>();

const showPassword = ref(false);
const inputRef = useTemplateRef('inputRef');

defineExpose({
    focus: () => inputRef.value?.inputRef?.focus(),
});
</script>

<template>
    <UInput
        ref="inputRef"
        :type="showPassword ? 'text' : 'password'"
        :autofocus="props.autofocus"
        :class="['w-full', props.class]"
        v-bind="$attrs"
    >
        <template #trailing>
            <UButton
                type="button"
                color="neutral"
                variant="ghost"
                size="xs"
                :icon="showPassword ? 'i-lucide-eye-off' : 'i-lucide-eye'"
                :aria-label="
                    $t(showPassword ? 'Hide password' : 'Show password')
                "
                :tabindex="-1"
                @click="showPassword = !showPassword"
            />
        </template>
    </UInput>
</template>
