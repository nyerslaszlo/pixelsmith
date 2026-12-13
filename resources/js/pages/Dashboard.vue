<script setup lang="ts">
import { Head, Link, usePage } from '@inertiajs/vue3';
import { trans } from 'laravel-vue-i18n';
import GenerationStatusBadges from '@/components/GenerationStatusBadges.vue';
import { useGenerationLiveProps } from '@/composables/useGenerationLiveProps';
import { dashboard } from '@/routes';
import { create, index, show } from '@/routes/generations';
import type { Generation } from '@/types';

const props = defineProps<{
    recentGenerations: Generation[];
}>();

useGenerationLiveProps({
    channel: `users.${usePage().props.auth.user.id}.generations`,
    props: ['recentGenerations'],
    active: () =>
        props.recentGenerations.some((generation) =>
            ['queued', 'processing'].includes(generation.status),
        ),
});

defineOptions({
    layout: {
        breadcrumbs: [
            {
                title: trans('Dashboard'),
                href: dashboard(),
            },
        ],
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
</script>

<template>
    <Head :title="$t('Dashboard')" />

    <div class="flex flex-1 flex-col gap-6 p-4 sm:p-6">
        <UPageHeader
            :title="$t('Dashboard')"
            :description="
                $t('Start a new image or check your latest generation results.')
            "
        />

        <div class="flex flex-wrap gap-3">
            <UButton
                :to="create.url()"
                icon="i-lucide-sparkles"
                :label="$t('Generate an image')"
            />
            <UButton
                :to="index.url()"
                color="neutral"
                variant="outline"
                icon="i-lucide-history"
                :label="$t('View generation history')"
            />
        </div>

        <UCard>
            <div class="space-y-5">
                <div class="space-y-1">
                    <h2 class="font-semibold text-highlighted">
                        {{ $t('Recent generations') }}
                    </h2>
                    <p class="text-sm text-muted">
                        {{
                            $t(
                                'Your five most recent requests and their current status.',
                            )
                        }}
                    </p>
                </div>

                <div
                    v-if="recentGenerations.length === 0"
                    class="flex flex-col items-center gap-3 py-8 text-center"
                >
                    <UIcon name="i-lucide-images" class="size-9 text-dimmed" />
                    <p class="text-sm text-muted">
                        {{
                            $t(
                                'Your submitted image requests will appear here.',
                            )
                        }}
                    </p>
                    <UButton
                        :to="create.url()"
                        :label="$t('Start your first generation')"
                    />
                </div>

                <ul v-else class="divide-y divide-muted">
                    <li
                        v-for="generation in recentGenerations"
                        :key="generation.uuid"
                    >
                        <Link
                            :href="show.url(generation.uuid)"
                            class="group flex flex-col gap-4 py-4 first:pt-0 last:pb-0 sm:flex-row sm:items-center sm:justify-between"
                        >
                            <div class="min-w-0 space-y-2">
                                <GenerationStatusBadges
                                    :status="generation.status"
                                    :stalled="generation.stalled"
                                />
                                <p
                                    class="line-clamp-2 font-medium break-words text-highlighted group-hover:text-primary"
                                >
                                    {{ generation.prompt }}
                                </p>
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
                            <div class="shrink-0 sm:text-right">
                                <template
                                    v-if="
                                        generation.actual_user_charge !== null
                                    "
                                >
                                    <p class="text-xs text-dimmed">
                                        {{ $t('Actual charge') }}
                                    </p>
                                    <p
                                        class="font-mono font-semibold text-highlighted tabular-nums"
                                    >
                                        ${{
                                            displayDecimal(
                                                generation.actual_user_charge,
                                            )
                                        }}
                                    </p>
                                </template>
                                <template v-else>
                                    <p class="text-xs text-dimmed">
                                        {{ $t('Nominal estimate') }}
                                    </p>
                                    <p
                                        class="font-mono font-semibold text-highlighted tabular-nums"
                                    >
                                        ${{
                                            displayDecimal(
                                                generation.quote.estimates
                                                    .nominal.user_charge,
                                            )
                                        }}
                                    </p>
                                </template>
                            </div>
                        </Link>
                    </li>
                </ul>
            </div>
        </UCard>
    </div>
</template>
