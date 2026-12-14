<script setup lang="ts">
import { computed } from 'vue';
import type { Generation } from '@/types';

const props = defineProps<{
    generation: Generation;
}>();

const imageStyle = computed(() => {
    const [width, height] = props.generation.size.split('x').map(Number);

    return {
        aspectRatio: `${width} / ${height}`,
        maxWidth: `min(100%, calc(70vh * ${width / height}))`,
    };
});
</script>

<template>
    <div
        :style="imageStyle"
        class="relative mx-auto w-full overflow-hidden rounded-xl border border-muted bg-elevated shadow-[0_20px_60px_-30px_rgb(0_0_0/0.8)]"
    >
        <div
            v-if="!generation.image_url"
            role="status"
            :aria-label="
                generation.status === 'processing'
                    ? $t('Your image is being generated')
                    : $t('Your image is queued')
            "
            class="absolute inset-0"
        >
            <USkeleton
                class="absolute inset-0 h-full w-full rounded-none motion-safe:animate-pulse"
            />
            <div
                class="pending-develop absolute inset-0 flex flex-col items-center justify-center gap-5 p-6 text-center text-muted"
            >
                <div aria-hidden="true" class="pending-tiles">
                    <span v-for="tile in 9" :key="tile"></span>
                </div>
                <div class="space-y-1">
                    <p class="text-sm font-medium text-highlighted">
                        {{
                            generation.status === 'processing'
                                ? $t('Developing your image')
                                : $t('Waiting to develop your image')
                        }}
                    </p>
                    <p class="text-xs">
                        {{ $t('You can leave this page and return later.') }}
                    </p>
                </div>
            </div>
        </div>
        <img
            v-else
            :key="generation.image_url"
            :src="generation.image_url"
            :alt="generation.prompt"
            class="image-reveal absolute inset-0 h-full w-full object-cover"
        />
    </div>
</template>

<style scoped>
.pending-develop {
    background: var(--ui-bg-elevated);
}

.pending-tiles {
    display: grid;
    grid-template-columns: repeat(3, 1.25rem);
    gap: 0.35rem;
}

.pending-tiles > span {
    aspect-ratio: 1;
    border-radius: 0.375rem;
    background: var(--ui-color-neutral-400);
    animation: pending-develop 1.8s cubic-bezier(0.16, 1, 0.3, 1) infinite
        alternate;
}

.pending-tiles > span:nth-child(2) {
    animation-delay: 120ms;
}
.pending-tiles > span:nth-child(3) {
    animation-delay: 240ms;
}
.pending-tiles > span:nth-child(4) {
    animation-delay: 360ms;
}
.pending-tiles > span:nth-child(5) {
    animation-delay: 480ms;
}
.pending-tiles > span:nth-child(6) {
    animation-delay: 600ms;
}
.pending-tiles > span:nth-child(7) {
    animation-delay: 720ms;
}
.pending-tiles > span:nth-child(8) {
    animation-delay: 840ms;
}
.pending-tiles > span:nth-child(9) {
    animation-delay: 960ms;
}

@keyframes pending-develop {
    from {
        opacity: 0.2;
        filter: blur(4px);
        transform: scale(0.82);
    }

    to {
        opacity: 0.85;
        filter: blur(0);
        transform: scale(1);
    }
}

.image-reveal {
    animation: image-reveal 650ms cubic-bezier(0.16, 1, 0.3, 1) both;
}

@keyframes image-reveal {
    from {
        opacity: 0.65;
        filter: blur(14px);
        transform: scale(1.035);
        clip-path: inset(6% round 0.75rem);
    }

    to {
        opacity: 1;
        filter: blur(0);
        transform: scale(1);
        clip-path: inset(0 round 0);
    }
}

@media (prefers-reduced-motion: reduce) {
    .image-reveal,
    .pending-tiles > span {
        animation: none;
    }
}
</style>
