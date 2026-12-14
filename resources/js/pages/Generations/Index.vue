<script setup lang="ts">
import { Head, Link, usePage } from '@inertiajs/vue3';
import { trans } from 'laravel-vue-i18n';
import GenerationStateSummary from '@/components/GenerationStateSummary.vue';
import GenerationStatusBadges from '@/components/GenerationStatusBadges.vue';
import { displayUserAmount, formatDate } from '@/lib/format';
import { generationCharge } from '@/composables/useGenerationCharge';
import { useGenerationLiveProps } from '@/composables/useGenerationLiveProps';
import { create, index, show } from '@/routes/generations';
import type { PaginatedGenerations } from '@/types';

const props = defineProps<{
    generations: PaginatedGenerations;
}>();

useGenerationLiveProps({
    channel: `users.${usePage().props.auth.user.id}.generations`,
    props: ['generations'],
    active: () =>
        props.generations.data.some((generation) =>
            ['queued', 'processing'].includes(generation.status),
        ),
});

defineOptions({
    layout: {
        breadcrumbs: [{ title: trans('History'), href: index() }],
    },
});
</script>

<template>
    <Head :title="$t('Generation history')" />

    <div class="history-list-page">
        <header class="history-header">
            <div>
                <h1>{{ $t('Generation history') }}</h1>
                <p>
                    {{ $t('Your image requests, current states and charges.') }}
                </p>
            </div>
            <UButton
                :to="create()"
                icon="i-lucide-sparkles"
                :label="$t('Generate an image')"
            />
        </header>

        <div v-if="generations.data.length === 0" class="history-empty">
            <UIcon name="i-lucide-images" class="size-10 text-dimmed" />
            <div>
                <h2 class="font-semibold text-highlighted">
                    {{ $t('No generations yet') }}
                </h2>
                <p class="mt-1 text-sm text-muted">
                    {{ $t('Your submitted image requests will appear here.') }}
                </p>
            </div>
            <UButton
                :to="create()"
                :label="$t('Start your first generation')"
            />
        </div>

        <div v-else class="history-list">
            <article
                v-for="generation in generations.data"
                :key="generation.uuid"
                class="history-row"
            >
                <Link
                    v-if="generation.image_url"
                    :href="show(generation.uuid)"
                    :aria-label="$t('View generation')"
                    class="rounded-lg focus-visible:outline-2 focus-visible:outline-offset-2 focus-visible:outline-primary"
                >
                    <img
                        :src="generation.image_url"
                        alt=""
                        loading="lazy"
                        class="history-thumb"
                    />
                </Link>
                <div v-else class="history-thumb-placeholder">
                    <UIcon name="i-lucide-image" class="size-6" />
                </div>

                <div class="history-main">
                    <div class="history-status">
                        <GenerationStatusBadges
                            :status="generation.status"
                            :stalled="generation.stalled"
                        />
                        <span class="history-date">{{
                            $t('Submitted :date', {
                                date: formatDate(generation.created_at),
                            })
                        }}</span>
                    </div>
                    <Link
                        :href="show(generation.uuid)"
                        class="history-prompt"
                        >{{ generation.prompt }}</Link
                    >
                    <p class="history-meta">
                        {{ generation.size.replace('x', ' × ') }} ·
                        {{
                            $t(
                                generation.quality.charAt(0).toUpperCase() +
                                    generation.quality.slice(1),
                            )
                        }}
                        <template v-if="generation.reference_images.length">
                            ·
                            {{
                                $t(':count reference images', {
                                    count: String(
                                        generation.reference_images.length,
                                    ),
                                })
                            }}</template
                        >
                    </p>
                </div>

                <div class="history-charge">
                    <div>
                        <p class="history-charge-label">
                            {{
                                generation.status === 'failed'
                                    ? $t('Charge')
                                    : generationCharge(generation).kind ===
                                        'actual'
                                      ? $t('Actual charge')
                                      : generationCharge(generation).kind ===
                                          'reservation'
                                        ? $t('Reserved maximum')
                                        : $t('Estimated charge')
                            }}
                        </p>
                        <p
                            v-if="generation.status === 'failed'"
                            class="history-amount"
                        >
                            {{ $t('No charge') }}
                        </p>
                        <template v-else>
                            <p class="history-amount">
                                <template
                                    v-if="
                                        generationCharge(generation).kind ===
                                        'actual'
                                    "
                                    >${{
                                        displayUserAmount(
                                            generationCharge(generation).amount,
                                        )
                                    }}</template
                                >
                                <template
                                    v-else-if="
                                        generationCharge(generation).kind ===
                                        'reservation'
                                    "
                                    >${{
                                        displayUserAmount(
                                            generationCharge(generation).amount,
                                        )
                                    }}</template
                                >
                                <template v-else
                                    >${{
                                        displayUserAmount(
                                            generation.quote.estimates.minimum
                                                .user_charge,
                                        )
                                    }}
                                    – ${{
                                        displayUserAmount(
                                            generation.quote.estimates.maximum
                                                .user_charge,
                                        )
                                    }}</template
                                >
                            </p>
                            <p class="history-note">
                                {{
                                    generationCharge(generation).kind ===
                                    'actual'
                                        ? $t('Based on actual token usage.')
                                        : generationCharge(generation).kind ===
                                            'reservation'
                                          ? $t(
                                                'Held until the final result; unused credits are released.',
                                            )
                                          : $t(
                                                'Final charge depends on actual token usage.',
                                            )
                                }}
                            </p>
                        </template>
                    </div>
                    <GenerationStateSummary
                        :generation="generation"
                        class="history-state"
                    />
                    <UButton
                        :to="show(generation.uuid)"
                        color="neutral"
                        variant="ghost"
                        trailing-icon="i-lucide-arrow-right"
                        :label="$t('View generation')"
                        class="history-charge-action"
                    />
                </div>
            </article>
        </div>

        <div v-if="generations.last_page > 1" class="history-pagination">
            <UButton
                :to="generations.prev_page_url ?? undefined"
                :disabled="!generations.prev_page_url"
                color="neutral"
                variant="outline"
                icon="i-lucide-arrow-left"
                :label="$t('Previous')"
            />
            <span>{{
                $t('Page :current of :last', {
                    current: String(generations.current_page),
                    last: String(generations.last_page),
                })
            }}</span>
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
