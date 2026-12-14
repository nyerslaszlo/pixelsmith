<script setup lang="ts">
import { ref, useTemplateRef, type HTMLAttributes } from 'vue';

const props = defineProps<{
    class?: HTMLAttributes['class'];
    autofocus?: boolean;
}>();

const inputRef = useTemplateRef('input-ref');
const showPassword = ref(false);

defineExpose({
    focus: () => inputRef.value?.inputRef?.focus(),
});
</script>

<template>
    <UInput
        ref="input-ref"
        :type="showPassword ? 'text' : 'password'"
        :autofocus="autofocus"
        v-bind="$attrs"
        :class="['w-full', props.class]"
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
