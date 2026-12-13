<script setup lang="ts">
import { Head, setLayoutProps } from '@inertiajs/vue3';
import { trans } from 'laravel-vue-i18n';
import { computed } from 'vue';
import { index, show } from '@/routes/generations';
import type { Generation, GenerationStatus } from '@/types';

const props = defineProps<{
    generation: Generation;
}>();

setLayoutProps({
    breadcrumbs: [
        {
            title: trans('History'),
            href: index(),
        },
        {
            title: trans('Generation Detail'),
            href: show(props.generation.uuid),
        },
    ],
});

const estimates = computed(() => [
    {
        key: 'minimum',
        label: trans('Minimum'),
        value: props.generation.quote.estimates.minimum,
    },
    {
        key: 'nominal',
        label: trans('Nominal'),
        value: props.generation.quote.estimates.nominal,
    },
    {
        key: 'maximum',
        label: trans('Maximum'),
        value: props.generation.quote.estimates.maximum,
    },
]);

function displayDecimal(amount: string): string {
    return amount.includes('.')
        ? amount.replace(/0+$/, '').replace(/\.$/, '')
        : amount;
}

function formatDate(value: string | null): string {
    if (!value) return '—';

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
    <Head :title="$t('Generation Detail')" />

    <div class="flex flex-1 flex-col gap-6 p-4 sm:p-6">
        <UPageHeader
            :title="$t('Generation Detail')"
            :description="
                $t(
                    'Inspect the original request, immutable quote and latest provider result.',
                )
            "
        />

        <div class="flex flex-wrap items-center justify-between gap-3">
            <div class="flex flex-wrap items-center gap-2">
                <UBadge
                    :color="statusColor(generation.status)"
                    variant="subtle"
                    :label="
                        $t(
                            generation.status.charAt(0).toUpperCase() +
                                generation.status.slice(1),
                        )
                    "
                />
                <UBadge
                    v-if="generation.stalled"
                    color="warning"
                    variant="soft"
                    :label="$t('Taking longer than expected')"
                />
            </div>
            <UButton
                :to="index()"
                color="neutral"
                variant="outline"
                icon="i-lucide-arrow-left"
                :label="$t('Back to History')"
            />
        </div>

        <UAlert
            v-if="generation.status === 'queued'"
            color="info"
            variant="soft"
            icon="i-lucide-clock-3"
            :title="
                generation.job?.available_at
                    ? $t('Waiting for generation capacity')
                    : $t('Generation queued')
            "
            :description="
                generation.job?.available_at
                    ? $t(
                          'Your request is saved. It will be submitted when global capacity is available; no provider request has been made yet.',
                      )
                    : $t(
                          'Your request is saved and its submission job is being handled. No progress percentage is available.',
                      )
            "
        />
        <UAlert
            v-else-if="generation.status === 'processing'"
            color="info"
            variant="soft"
            icon="i-lucide-loader-circle"
            :title="$t('Pixelforge is processing this generation')"
            :description="
                $t(
                    'The provider has accepted your request. No progress percentage is available.',
                )
            "
        />
        <UAlert
            v-else-if="generation.status === 'failed'"
            color="error"
            variant="soft"
            icon="i-lucide-circle-x"
            :title="$t('This generation did not produce an image')"
            :description="
                $t(
                    'No charge applies. You can return to Generate to revise the request and obtain a fresh quote.',
                )
            "
        />

        <div class="grid items-start gap-6 xl:grid-cols-[minmax(0,1fr)_24rem]">
            <div class="space-y-6">
                <UCard v-if="generation.image_url">
                    <div class="space-y-4">
                        <h2 class="font-semibold text-highlighted">
                            {{ $t('Generated image') }}
                        </h2>
                        <img
                            :src="generation.image_url"
                            :alt="generation.prompt"
                            class="h-auto w-full rounded-lg border border-muted"
                        />
                        <p class="text-xs text-muted">
                            {{
                                $t('Signed image expires :date', {
                                    date: formatDate(
                                        generation.image_url_expires_at,
                                    ),
                                })
                            }}
                        </p>
                    </div>
                </UCard>

                <UCard>
                    <div class="space-y-6">
                        <div class="space-y-2">
                            <h2 class="font-semibold text-highlighted">
                                {{ $t('Prompt') }}
                            </h2>
                            <p class="whitespace-pre-wrap text-highlighted">
                                {{ generation.prompt }}
                            </p>
                        </div>

                        <dl class="grid gap-4 sm:grid-cols-2">
                            <div>
                                <dt
                                    class="text-xs font-medium text-dimmed uppercase"
                                >
                                    {{ $t('Size') }}
                                </dt>
                                <dd class="mt-1 text-sm text-highlighted">
                                    {{ generation.size }}
                                </dd>
                            </div>
                            <div>
                                <dt
                                    class="text-xs font-medium text-dimmed uppercase"
                                >
                                    {{ $t('Quality') }}
                                </dt>
                                <dd class="mt-1 text-sm text-highlighted">
                                    {{
                                        $t(
                                            generation.quality
                                                .charAt(0)
                                                .toUpperCase() +
                                                generation.quality.slice(1),
                                        )
                                    }}
                                </dd>
                            </div>
                            <div>
                                <dt
                                    class="text-xs font-medium text-dimmed uppercase"
                                >
                                    {{ $t('Submitted') }}
                                </dt>
                                <dd class="mt-1 text-sm text-highlighted">
                                    {{ formatDate(generation.created_at) }}
                                </dd>
                            </div>
                            <div>
                                <dt
                                    class="text-xs font-medium text-dimmed uppercase"
                                >
                                    {{ $t('Provider accepted') }}
                                </dt>
                                <dd class="mt-1 text-sm text-highlighted">
                                    {{ formatDate(generation.accepted_at) }}
                                </dd>
                            </div>
                        </dl>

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
                        <p v-else class="text-sm text-muted">
                            {{ $t('No reference images were included.') }}
                        </p>

                        <UButton
                            v-if="generation.retry_of_uuid"
                            :to="show(generation.retry_of_uuid)"
                            color="neutral"
                            variant="outline"
                            icon="i-lucide-history"
                            :label="$t('View the generation this retries')"
                        />
                    </div>
                </UCard>
            </div>

            <div class="space-y-6">
                <UCard>
                    <div class="space-y-5">
                        <div>
                            <h2 class="font-semibold text-highlighted">
                                {{ $t('Quote snapshot') }}
                            </h2>
                            <p class="mt-1 text-sm text-muted">
                                {{
                                    $t(
                                        'Includes a global markup of :markup%.',
                                        {
                                            markup: displayDecimal(
                                                generation.quote
                                                    .markup_percentage,
                                            ),
                                        },
                                    )
                                }}
                            </p>
                        </div>
                        <dl class="divide-y divide-muted">
                            <div
                                v-for="estimate in estimates"
                                :key="estimate.key"
                                class="grid grid-cols-[1fr_auto] gap-4 py-3 first:pt-0 last:pb-0"
                            >
                                <dt class="text-sm text-muted">
                                    {{ estimate.label }}
                                </dt>
                                <dd
                                    class="text-right font-mono font-semibold text-highlighted tabular-nums"
                                >
                                    ${{
                                        displayDecimal(
                                            estimate.value.user_charge,
                                        )
                                    }}
                                </dd>
                                <dd
                                    class="col-span-2 text-right text-xs text-muted"
                                >
                                    {{
                                        $t('Provider cost: :cost USD', {
                                            cost: displayDecimal(
                                                estimate.value.provider_cost,
                                            ),
                                        })
                                    }}
                                </dd>
                            </div>
                        </dl>
                    </div>
                </UCard>

                <UCard>
                    <dl class="space-y-4 text-sm">
                        <div>
                            <dt class="font-medium text-highlighted">
                                {{ $t('Current queued state') }}
                            </dt>
                            <dd class="mt-1 text-muted">
                                <template v-if="generation.job">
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
                            </dd>
                            <dd
                                v-if="generation.job?.progress"
                                class="mt-1 text-muted"
                            >
                                {{ generation.job.progress }}
                            </dd>
                        </div>
                        <div v-if="generation.actual_user_charge !== null">
                            <dt class="font-medium text-highlighted">
                                {{ $t('Actual charge') }}
                            </dt>
                            <dd
                                class="mt-1 font-mono text-xl font-semibold text-highlighted tabular-nums"
                            >
                                ${{
                                    displayDecimal(
                                        generation.actual_user_charge,
                                    )
                                }}
                            </dd>
                            <dd class="mt-1 text-xs text-muted">
                                {{
                                    $t('Provider cost: :cost USD', {
                                        cost: displayDecimal(
                                            generation.actual_provider_cost ??
                                                '0',
                                        ),
                                    })
                                }}
                            </dd>
                        </div>
                        <div>
                            <dt class="font-medium text-highlighted">
                                {{ $t('Provider completed') }}
                            </dt>
                            <dd class="mt-1 text-muted">
                                {{
                                    formatDate(generation.provider_completed_at)
                                }}
                            </dd>
                        </div>
                    </dl>
                </UCard>
            </div>
        </div>
    </div>
</template>
