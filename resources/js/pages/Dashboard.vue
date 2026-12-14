<script setup lang="ts">
import { computed, onMounted, ref, watch } from 'vue';
import { Head, setLayoutProps } from '@inertiajs/vue3';
import { useGenerationPolling } from '@/composables/useGenerationPolling';
import { useGenerationRetry } from '@/composables/useGenerationRetry';
import type {
    CreditBalance,
    CreditPack,
    Generation,
    PaginatedGenerations,
} from '@/types';
import GenerationDetailModal from '@/components/GenerationDetailModal.vue';
import GenerationGallery from '@/components/GenerationGallery.vue';

const props = defineProps<{
    generations: PaginatedGenerations;
    sizes: string[];
    qualities: string[];
    maximumReferenceImages: number;
    creditBalance: CreditBalance;
    creditPack: CreditPack;
}>();

const { clearRetryTarget, setRetryTarget } = useGenerationRetry();

useGenerationPolling({
    props: ['generations', 'creditBalance'],
    active: () =>
        props.generations.data.some((generation) =>
            ['queued', 'processing'].includes(generation.status),
        ),
});

const showDetailModal = ref(false);
const selectedUuid = ref<string | null>(null);

const selectedGeneration = computed<Generation | null>(
    () =>
        props.generations.data.find(
            (generation) => generation.uuid === selectedUuid.value,
        ) ?? null,
);

const handleSelectGeneration = (generation: Generation): void => {
    selectedUuid.value = generation.uuid;
    showDetailModal.value = true;
};

const handleRetryGeneration = (generation: Generation): void => {
    setRetryTarget(generation);
    showDetailModal.value = false;
};

setLayoutProps({
    sizes: props.sizes,
    qualities: props.qualities,
    maximumReferenceImages: props.maximumReferenceImages,
    creditBalance: props.creditBalance,
    creditPack: props.creditPack,
});

onMounted(() => clearRetryTarget());

watch(
    () => props.creditBalance,
    (creditBalance) => setLayoutProps({ creditBalance }),
);
</script>

<template>
    <div class="mx-auto w-full max-w-[96rem] p-4 sm:p-6 lg:p-8">
        <Head :title="$t('History')" />

        <header
            class="mb-6 flex flex-col gap-2 border-b border-muted pb-5 sm:flex-row sm:items-end sm:justify-between"
        >
            <h1 class="text-2xl font-semibold tracking-tight text-highlighted">
                {{ $t('History') }}
            </h1>
            <p class="text-sm text-muted tabular-nums">
                {{
                    $t(
                        generations.total === 1
                            ? ':count generation'
                            : ':count generations',
                        {
                            count: String(generations.total),
                        },
                    )
                }}
            </p>
        </header>

        <GenerationGallery
            :generations="generations"
            @select="handleSelectGeneration"
        />

        <GenerationDetailModal
            v-model:open="showDetailModal"
            :generation="selectedGeneration"
            @retry="handleRetryGeneration"
        />
    </div>
</template>
