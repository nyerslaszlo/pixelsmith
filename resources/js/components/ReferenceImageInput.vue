<script setup lang="ts">
defineProps<{
    index: number;
}>();

const url = defineModel<string>({ required: true });

defineEmits<{
    remove: [];
}>();
</script>

<template>
    <div class="flex items-center gap-2">
        <UInput
            v-model="url"
            type="url"
            :placeholder="$t('https://example.com/image.png')"
            :aria-label="
                $t('Reference image :number', {
                    number: String(index + 1),
                })
            "
            class="w-full"
        />
        <UButton
            icon="i-lucide-x"
            color="neutral"
            variant="ghost"
            :aria-label="
                $t('Remove reference image :number', {
                    number: String(index + 1),
                })
            "
            @click="$emit('remove')"
        />
    </div>
</template>
