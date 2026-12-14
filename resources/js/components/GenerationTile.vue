<script setup lang="ts">
import { computed } from 'vue';
import { generationCharge } from '@/composables/useGenerationCharge';
import { displayUserAmount } from '@/lib/format';
import type { Generation } from '@/types';

const props = defineProps<{
    generation: Generation;
}>();

const charge = computed(() => generationCharge(props.generation));
const imageAspectRatio = computed(() => {
    const [width, height] = props.generation.size.split('x').map(Number);

    return width > 0 && height > 0 ? `${width} / ${height}` : '1 / 1';
});
const isPending = computed(() =>
    ['queued', 'processing'].includes(props.generation.status),
);
const pendingIcon = computed(() =>
    props.generation.status === 'processing'
        ? 'i-lucide-loader-circle'
        : 'i-lucide-clock-3',
);
const statusLabel = computed(
    () =>
        props.generation.status.charAt(0).toUpperCase() +
        props.generation.status.slice(1),
);
const statusDotClass = computed(
    () =>
        ({
            succeeded: 'bg-emerald-400',
            failed: 'bg-red-400',
            processing: 'bg-blue-400',
            queued: 'bg-amber-400',
        })[props.generation.status],
);

defineEmits<{
    select: [];
}>();
</script>

<template>
    <button
        type="button"
        :style="{ aspectRatio: imageAspectRatio }"
        :aria-label="`${$t('Open generation details')}: ${generation.prompt}`"
        @click="$emit('select')"
        class="group relative block w-full overflow-hidden rounded-xl border border-muted bg-elevated text-left focus-visible:outline-2 focus-visible:outline-offset-2 focus-visible:outline-primary"
    >
        <img
            v-if="generation.image_url"
            :src="generation.image_url"
            :alt="generation.prompt"
            loading="lazy"
            decoding="async"
            class="absolute inset-0 h-full w-full object-cover transition-transform duration-500 ease-out group-hover:scale-[1.015]"
        />
        <div
            v-else
            class="absolute inset-0 flex flex-col items-center justify-center gap-3 bg-elevated text-muted"
        >
            <UIcon
                :name="pendingIcon"
                class="size-7"
                :class="{ 'motion-safe:animate-spin': isPending }"
            />
            <span class="max-w-[18ch] text-center text-xs leading-4">
                {{
                    generation.status === 'failed'
                        ? $t('No image was produced')
                        : generation.status === 'processing'
                          ? $t('Developing your image')
                          : $t('Waiting to start')
                }}
            </span>
        </div>

        <div
            aria-hidden="true"
            class="absolute inset-0 bg-gradient-to-t from-black/80 via-black/10 to-black/20"
        ></div>

        <div
            class="absolute inset-x-0 top-0 flex flex-wrap items-start gap-1.5 p-3"
        >
            <span
                class="inline-flex items-center gap-1.5 rounded-md bg-black/70 px-2 py-1 text-xs font-medium text-white ring-1 ring-white/15"
            >
                <span
                    aria-hidden="true"
                    class="size-1.5 rounded-full"
                    :class="statusDotClass"
                ></span>
                {{ $t(statusLabel) }}
            </span>
            <span
                v-if="generation.stalled"
                class="rounded-md bg-amber-950/80 px-2 py-1 text-xs font-medium text-amber-200 ring-1 ring-amber-400/30"
            >
                {{ $t('Taking longer than expected') }}
            </span>
        </div>

        <div class="absolute inset-x-0 bottom-0 space-y-2 p-3">
            <p class="line-clamp-2 text-sm font-medium text-white">
                {{ generation.prompt }}
            </p>
            <p class="text-xs font-medium text-white/90 tabular-nums">
                {{
                    generation.status === 'failed'
                        ? $t('No charge')
                        : `$${displayUserAmount(charge.amount)}`
                }}
            </p>
        </div>
    </button>
</template>
