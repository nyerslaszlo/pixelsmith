<script setup lang="ts">
import ReferenceImageInput from '@/components/ReferenceImageInput.vue';

defineProps<{
    maximum: number;
    error?: string;
    compact?: boolean;
}>();

const referenceImages = defineModel<string[]>({ required: true });

const handleUpdateReference = (index: number, value: string): void => {
    const next = [...referenceImages.value];
    next[index] = value;
    referenceImages.value = next;
};

const handleRemoveReference = (index: number): void => {
    referenceImages.value = referenceImages.value.filter(
        (_, current) => current !== index,
    );
};

const handleAddReference = (): void => {
    referenceImages.value = [...referenceImages.value, ''];
};
</script>

<template>
    <UFormField
        name="reference_images"
        :label="$t('Reference images')"
        :description="
            compact ? undefined : $t('Add up to four HTTP(S) image URLs.')
        "
        :hint="$t('Optional')"
        :error="error"
    >
        <div class="space-y-2 pt-1">
            <ReferenceImageInput
                v-for="(reference, i) in referenceImages"
                :key="`reference-image-${i}`"
                :model-value="reference"
                :index="i"
                @update:model-value="handleUpdateReference(i, $event)"
                @remove="handleRemoveReference(i)"
            />
            <button
                v-if="referenceImages.length < maximum"
                type="button"
                @click="handleAddReference"
                class="group flex w-full items-center gap-2.5 rounded-md border border-muted bg-elevated/30 px-2.5 py-2 text-left text-xs font-medium text-default transition-colors hover:border-accented hover:bg-elevated focus-visible:outline-3 focus-visible:outline-primary/25"
            >
                <span
                    class="flex size-5 shrink-0 items-center justify-center rounded-full bg-primary/10 text-highlighted transition-colors group-hover:bg-primary/15"
                >
                    <UIcon
                        name="i-lucide-plus"
                        aria-hidden="true"
                        class="size-3.5"
                    />
                </span>
                <span>{{ $t('Add reference image') }}</span>
            </button>
        </div>
    </UFormField>
</template>
