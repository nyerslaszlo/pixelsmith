import { ref } from 'vue';
import type { Generation } from '@/types';

const retryTarget = ref<Generation | null>(null);

export function useGenerationRetry() {
    return {
        retryTarget,
        setRetryTarget(generation: Generation): void {
            retryTarget.value = generation;
        },
        clearRetryTarget(): void {
            retryTarget.value = null;
        },
    };
}
