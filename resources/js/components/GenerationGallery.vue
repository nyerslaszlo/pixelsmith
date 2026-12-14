<script setup lang="ts">
import { computed } from 'vue';
import type { Generation, PaginatedGenerations } from '@/types';
import GenerationTile from '@/components/GenerationTile.vue';

const props = defineProps<{
    generations: PaginatedGenerations;
}>();

const isEmpty = computed(() => props.generations.data.length === 0);

defineEmits<{
    select: [generation: Generation];
}>();
</script>

<template>
    <div>
        <div
            v-if="isEmpty"
            class="grid justify-items-center gap-4 px-6 py-16 text-center"
        >
            <UIcon name="i-lucide-images" class="size-10 text-dimmed" />
            <div>
                <h2 class="font-semibold text-highlighted">
                    {{ $t('No generations yet') }}
                </h2>
                <p class="mt-1 max-w-sm text-sm text-muted">
                    {{
                        $t(
                            'Use the generator to create your first image. It will appear here in your gallery.',
                        )
                    }}
                </p>
            </div>
            <UDashboardSidebarToggle
                icon="i-lucide-sparkles"
                :label="$t('Open generator')"
                size="sm"
                class="lg:hidden"
            />
        </div>

        <div
            v-else
            class="columns-1 gap-3 [column-gap:0.75rem] sm:columns-2 lg:columns-3 2xl:columns-4"
        >
            <GenerationTile
                v-for="generation in generations.data"
                :key="generation.uuid"
                :generation="generation"
                @select="$emit('select', generation)"
                class="mb-3 break-inside-avoid"
            />
        </div>

        <div
            v-if="generations.last_page > 1"
            class="flex items-center justify-between gap-4 border-t border-muted pt-5 text-sm text-muted"
        >
            <UButton
                :to="generations.prev_page_url ?? undefined"
                :disabled="!generations.prev_page_url"
                color="neutral"
                variant="outline"
                icon="i-lucide-arrow-left"
                :label="$t('Previous')"
            />
            <span>
                {{
                    $t('Page :current of :last', {
                        current: String(generations.current_page),
                        last: String(generations.last_page),
                    })
                }}
            </span>
            <UButton
                :to="generations.next_page_url ?? undefined"
                :disabled="!generations.next_page_url"
                color="neutral"
                variant="outline"
                trailing-icon="i-lucide-arrow-right"
                :label="$t('Next')"
            />
        </div>
    </div>
</template>
