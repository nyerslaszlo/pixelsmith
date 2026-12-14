<script setup lang="ts">
import { ref, watch } from 'vue';
import { useGenerationRetry } from '@/composables/useGenerationRetry';
import type { CreditBalance, CreditPack } from '@/types';
import GenerationComposer from '@/components/GenerationComposer.vue';

defineProps<{
    sizes: string[];
    qualities: string[];
    maximumReferenceImages: number;
    creditBalance: CreditBalance;
    creditPack: CreditPack;
}>();

const { retryTarget } = useGenerationRetry();
const isOpen = ref(false);
const isCollapsed = ref(false);

watch(
    retryTarget,
    (generation) => {
        if (!generation) {
            return;
        }

        isOpen.value = true;
        isCollapsed.value = false;
    },
    { immediate: true },
);
</script>

<template>
    <UDashboardSidebar
        v-model:open="isOpen"
        v-model:collapsed="isCollapsed"
        collapsible
        :default-size="24"
        :min-size="20"
        :max-size="30"
        :collapsed-size="0"
    >
        <template #header="{ collapsed }">
            <div v-if="!collapsed">
                <h2 class="text-sm font-semibold text-highlighted">
                    {{ $t('New generation') }}
                </h2>
            </div>
        </template>

        <template #default="{ collapsed }">
            <div v-if="!collapsed" class="-mb-2 flex min-h-0 flex-1 flex-col">
                <GenerationComposer
                    :sizes="sizes"
                    :qualities="qualities"
                    :maximum-reference-images="maximumReferenceImages"
                    :credit-balance="creditBalance"
                    :credit-pack="creditPack"
                    :retry-of="retryTarget"
                    compact
                />
            </div>
        </template>
    </UDashboardSidebar>
</template>
