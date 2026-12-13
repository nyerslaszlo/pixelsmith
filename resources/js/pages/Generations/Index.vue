<script setup lang="ts">
import { Head } from '@inertiajs/vue3';
import { trans } from 'laravel-vue-i18n';
import { create, index, show } from '@/routes/generations';
import type { GenerationStatus, PaginatedGenerations } from '@/types';

defineProps<{
    generations: PaginatedGenerations;
}>();

defineOptions({
    layout: {
        breadcrumbs: [{ title: trans('History'), href: index() }],
    },
});

function displayDecimal(amount: string): string {
    return amount.includes('.')
        ? amount.replace(/0+$/, '').replace(/\.$/, '')
        : amount;
}

function formatDate(value: string): string {
    return new Intl.DateTimeFormat('en', {
        dateStyle: 'medium',
        timeStyle: 'short',
    }).format(new Date(value));
}

function statusColor(
    status: GenerationStatus,
): 'success' | 'error' | 'info' | 'warning' {
    if (status === 'succeeded') return 'success';
    if (status === 'failed') return 'error';
    if (status === 'processing') return 'info';

    return 'warning';
}
</script>

<template>
    <Head :title="$t('Generation history')" />

    <div class="flex flex-1 flex-col gap-6 p-4 sm:p-6">
        <UPageHeader
            :title="$t('Generation history')"
            :description="
                $t(
                    'Review your requests, snapshotted quotes and current provider state.',
                )
            "
        />

        <div class="flex justify-end">
            <UButton
                :to="create()"
                icon="i-lucide-sparkles"
                :label="$t('Generate an image')"
            />
        </div>

        <UCard v-if="generations.data.length === 0">
            <div class="flex flex-col items-center gap-4 py-8 text-center">
                <UIcon name="i-lucide-images" class="size-10 text-dimmed" />
                <div class="space-y-1">
                    <h2 class="font-semibold text-highlighted">
                        {{ $t('No generations yet') }}
                    </h2>
                    <p class="text-sm text-muted">
                        {{
                            $t(
                                'Your submitted image requests will appear here.',
                            )
                        }}
                    </p>
                </div>
                <UButton
                    :to="create()"
                    :label="$t('Start your first generation')"
                />
            </div>
        </UCard>

        <div v-else class="grid gap-5">
            <UCard
                v-for="generation in generations.data"
                :key="generation.uuid"
            >
                <div class="grid gap-6 lg:grid-cols-[minmax(0,1fr)_18rem]">
                    <div class="space-y-5">
                        <div
                            class="flex flex-wrap items-start justify-between gap-3"
                        >
                            <div class="space-y-2">
                                <div class="flex flex-wrap items-center gap-2">
                                    <UBadge
                                        :color="statusColor(generation.status)"
                                        variant="subtle"
                                        :label="
                                            $t(
                                                generation.status
                                                    .charAt(0)
                                                    .toUpperCase() +
                                                    generation.status.slice(1),
                                            )
                                        "
                                    />
                                    <UBadge
                                        v-if="generation.stalled"
                                        color="warning"
                                        variant="soft"
                                        :label="
                                            $t('Taking longer than expected')
                                        "
                                    />
                                </div>
                                <p class="text-xs text-dimmed">
                                    {{
                                        $t('Submitted :date', {
                                            date: formatDate(
                                                generation.created_at,
                                            ),
                                        })
                                    }}
                                </p>
                            </div>
                            <UButton
                                :to="show(generation.uuid)"
                                color="neutral"
                                variant="outline"
                                trailing-icon="i-lucide-arrow-right"
                                :label="$t('View generation')"
                            />
                        </div>

                        <p
                            class="font-medium whitespace-pre-wrap text-highlighted"
                        >
                            {{ generation.prompt }}
                        </p>

                        <div class="flex flex-wrap gap-2 text-sm text-muted">
                            <UBadge
                                color="neutral"
                                variant="outline"
                                :label="generation.size"
                            />
                            <UBadge
                                color="neutral"
                                variant="outline"
                                :label="
                                    $t(':quality quality', {
                                        quality: $t(
                                            generation.quality
                                                .charAt(0)
                                                .toUpperCase() +
                                                generation.quality.slice(1),
                                        ),
                                    })
                                "
                            />
                        </div>

                        <div
                            v-if="generation.reference_images.length"
                            class="space-y-2"
                        >
                            <h3 class="text-sm font-medium text-highlighted">
                                {{ $t('Reference images') }}
                            </h3>
                            <ul class="space-y-1 text-sm break-all">
                                <li
                                    v-for="url in generation.reference_images"
                                    :key="url"
                                >
                                    <a
                                        :href="url"
                                        target="_blank"
                                        rel="noopener noreferrer"
                                        class="text-primary hover:underline"
                                    >
                                        {{ url }}
                                    </a>
                                </li>
                            </ul>
                        </div>
                    </div>

                    <div class="space-y-4 lg:border-l lg:border-muted lg:pl-6">
                        <div>
                            <p
                                class="text-xs font-medium tracking-wide text-dimmed uppercase"
                            >
                                {{ $t('Nominal estimate') }}
                            </p>
                            <p
                                class="mt-1 font-mono text-xl font-semibold text-highlighted tabular-nums"
                            >
                                ${{
                                    displayDecimal(
                                        generation.quote.estimates.nominal
                                            .user_charge,
                                    )
                                }}
                            </p>
                            <p class="mt-1 text-xs text-muted">
                                {{
                                    $t(':minimum to :maximum USD', {
                                        minimum: displayDecimal(
                                            generation.quote.estimates.minimum
                                                .user_charge,
                                        ),
                                        maximum: displayDecimal(
                                            generation.quote.estimates.maximum
                                                .user_charge,
                                        ),
                                    })
                                }}
                            </p>
                        </div>

                        <div class="text-sm">
                            <p class="font-medium text-highlighted">
                                {{ $t('Current queued state') }}
                            </p>
                            <p class="mt-1 text-muted">
                                <template
                                    v-if="
                                        generation.job?.status === 'pending' &&
                                        generation.job.available_at
                                    "
                                >
                                    {{
                                        $t(
                                            'Waiting for global generation capacity',
                                        )
                                    }}
                                </template>
                                <template v-else-if="generation.job">
                                    {{
                                        $t('Submission job: :status', {
                                            status: generation.job.status,
                                        })
                                    }}
                                </template>
                                <template v-else>{{
                                    $t('Provider state: :status', {
                                        status: generation.status,
                                    })
                                }}</template>
                            </p>
                            <p
                                v-if="generation.job?.progress"
                                class="mt-1 text-muted"
                            >
                                {{ generation.job.progress }}
                            </p>
                        </div>
                    </div>
                </div>
            </UCard>
        </div>

        <div
            v-if="generations.last_page > 1"
            class="flex items-center justify-between gap-4"
        >
            <UButton
                :to="generations.prev_page_url ?? undefined"
                :disabled="!generations.prev_page_url"
                color="neutral"
                variant="outline"
                icon="i-lucide-arrow-left"
                :label="$t('Previous')"
            />
            <span class="text-sm text-muted">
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
