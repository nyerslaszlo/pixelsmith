<script setup lang="ts">
import { Head, setLayoutProps, usePage } from '@inertiajs/vue3';
import { trans } from 'laravel-vue-i18n';
import { computed } from 'vue';
import GenerationAdminDiagnostics from '@/components/GenerationAdminDiagnostics.vue';
import GenerationChargeStatus from '@/components/GenerationChargeStatus.vue';
import GenerationStatusBadges from '@/components/GenerationStatusBadges.vue';
import { useGenerationLiveProps } from '@/composables/useGenerationLiveProps';
import { displayUserAmount, formatDate } from '@/lib/format';
import { index, show } from '@/routes/generations';
import { create as retry } from '@/routes/generations/retry';
import type { Generation } from '@/types';

const props = defineProps<{
    generation: Generation;
}>();

const user = usePage().props.auth.user;

useGenerationLiveProps({
    channel:
        user.role === 'admin'
            ? 'admin.generations'
            : `generations.${props.generation.uuid}`,
    props: ['generation'],
    active: () => ['queued', 'processing'].includes(props.generation.status),
    generationUuid: () => props.generation.uuid,
});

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

const imageStyle = computed(() => {
    const [width, height] = props.generation.size.split('x').map(Number);

    return {
        aspectRatio: `${width} / ${height}`,
        maxWidth: `min(100%, calc(70vh * ${width / height}))`,
    };
});

const failureCopy = computed(() => {
    const failure = props.generation.failure;

    if (!failure) return null;

    if (failure.type === 'ambiguous') {
        return {
            title: trans("We're still confirming the result"),
            description:
                props.generation.job?.status === 'pending'
                    ? trans(
                          'Another attempt is scheduled using the original request, so no duplicate generation will be created.',
                      )
                    : trans(
                          'Automatic attempts could not confirm the outcome. Check back later and do not create a duplicate request.',
                      ),
        };
    }

    const copy = {
        service_unavailable: {
            title: 'Generation is temporarily unavailable',
            description:
                'We could not submit this request. Try again later or contact support if the problem continues. No charge applies.',
        },
        content_policy: {
            title: 'The request was not accepted',
            description:
                'Revise the prompt and reference images to meet our content guidelines, then obtain a fresh quote. No charge applies.',
        },
        invalid_request: {
            title: 'The request could not be submitted',
            description:
                'Review the prompt, size, quality and reference images before starting a new request. No charge applies.',
        },
        submission_conflict: {
            title: 'This request could not be submitted safely',
            description:
                'Start a new request from Generate rather than resubmitting this one. No charge applies.',
        },
        daily_limit: {
            title: 'The daily generation limit has been reached',
            description:
                'Try a new request after midnight UTC. No charge applies and this request will not retry automatically.',
        },
        provider_unavailable: {
            title: 'We could not start this generation',
            description:
                'Automatic attempts have finished. Try a new request later. No charge applies.',
        },
        generation_failed: {
            title: 'This generation did not produce an image',
            description:
                'No charge applies. You can return to Generate to revise the request and obtain a fresh quote.',
        },
    } as const;

    return {
        title: trans(copy[failure.type].title),
        description: trans(copy[failure.type].description),
    };
});
</script>

<template>
    <Head :title="$t('Generation details')" />

    <div
        class="mx-auto flex w-full max-w-6xl flex-1 flex-col gap-8 p-4 sm:p-6 lg:p-8"
    >
        <header
            class="flex flex-col gap-6 border-b border-muted pb-6 lg:flex-row lg:items-start lg:justify-between"
        >
            <div class="space-y-3">
                <h1
                    class="text-2xl font-semibold tracking-tight text-highlighted"
                >
                    {{ $t('Generation details') }}
                </h1>
                <GenerationStatusBadges
                    :status="generation.status"
                    :stalled="generation.stalled"
                />
            </div>
            <div class="flex flex-wrap items-center gap-5 lg:justify-end">
                <GenerationChargeStatus :generation="generation" />
                <UButton
                    v-if="generation.can_retry"
                    :to="retry(generation.uuid)"
                    icon="i-lucide-refresh-cw"
                    :label="$t('Retry with a fresh quote')"
                />
            </div>
        </header>

        <UAlert
            v-if="generation.failure?.type === 'ambiguous'"
            color="warning"
            variant="soft"
            icon="i-lucide-cloud-alert"
            :title="failureCopy?.title"
            :description="failureCopy?.description"
        />
        <UAlert
            v-else-if="generation.stalled"
            color="warning"
            variant="soft"
            icon="i-lucide-clock-alert"
            :title="$t('Taking longer than expected')"
            :description="
                $t(
                    'We don\'t have a final result yet. We\'ll keep checking automatically; check back later and don\'t create a duplicate request.',
                )
            "
        />
        <UAlert
            v-else-if="generation.status === 'queued'"
            color="info"
            variant="soft"
            icon="i-lucide-clock-3"
            :title="
                generation.job?.available_at
                    ? $t('Waiting to start')
                    : $t('Generation queued')
            "
            :description="
                generation.job?.available_at
                    ? $t(
                          'Your request is saved and will continue automatically when capacity is available.',
                      )
                    : $t(
                          'Your request is saved and will continue automatically. You can leave this page and return later.',
                      )
            "
        />
        <UAlert
            v-else-if="generation.status === 'processing'"
            color="info"
            variant="soft"
            icon="i-lucide-loader-circle"
            :title="$t('Generating your image')"
            :description="
                $t(
                    'Your request is underway. This page will update when your image is ready.',
                )
            "
        />
        <UAlert
            v-else-if="generation.status === 'failed'"
            color="error"
            variant="soft"
            icon="i-lucide-circle-x"
            :title="failureCopy?.title"
            :description="failureCopy?.description"
        />

        <div
            class="grid items-start gap-8 xl:grid-cols-[minmax(0,1fr)_20rem] xl:gap-10"
        >
            <div class="min-w-0 space-y-8">
                <section
                    v-if="
                        generation.image_url ||
                        ['queued', 'processing'].includes(generation.status)
                    "
                    :aria-label="$t('Generated image')"
                    class="space-y-3"
                >
                    <div
                        class="relative mx-auto w-full overflow-hidden rounded-xl border border-muted bg-elevated shadow-[0_20px_60px_-30px_rgb(0_0_0/0.8)]"
                        :style="imageStyle"
                    >
                        <div
                            v-if="!generation.image_url"
                            class="absolute inset-0"
                            role="status"
                            :aria-label="
                                generation.status === 'processing'
                                    ? $t('Your image is being generated')
                                    : $t('Your image is queued')
                            "
                        >
                            <USkeleton
                                class="absolute inset-0 h-full w-full rounded-none motion-safe:animate-pulse"
                            />
                            <div
                                class="pending-develop absolute inset-0 flex flex-col items-center justify-center gap-5 p-6 text-center text-muted"
                            >
                                <div class="pending-tiles" aria-hidden="true">
                                    <span v-for="tile in 9" :key="tile"></span>
                                </div>
                                <div class="space-y-1">
                                    <p
                                        class="text-sm font-medium text-highlighted"
                                    >
                                        {{
                                            generation.status === 'processing'
                                                ? $t('Developing your image')
                                                : $t(
                                                      'Waiting to develop your image',
                                                  )
                                        }}
                                    </p>
                                    <p class="text-xs">
                                        {{
                                            $t(
                                                'You can leave this page and return later.',
                                            )
                                        }}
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
                    <p v-if="generation.image_url" class="text-xs text-muted">
                        {{
                            $t('Signed image expires :date', {
                                date: formatDate(
                                    generation.image_url_expires_at,
                                ),
                            })
                        }}
                    </p>
                </section>

                <section aria-labelledby="prompt-heading" class="space-y-6">
                    <div class="space-y-2">
                        <h2
                            id="prompt-heading"
                            class="text-sm font-medium text-highlighted"
                        >
                            {{ $t('Prompt') }}
                        </h2>
                        <p
                            class="max-w-prose leading-7 whitespace-pre-wrap text-default"
                        >
                            {{ generation.prompt }}
                        </p>
                    </div>

                    <div
                        v-if="generation.reference_images.length"
                        class="space-y-3"
                    >
                        <h3 class="text-sm font-medium text-highlighted">
                            {{ $t('Reference images') }}
                        </h3>
                        <ul class="space-y-2 text-sm break-all">
                            <li
                                v-for="url in generation.reference_images"
                                :key="url"
                            >
                                <a
                                    :href="url"
                                    target="_blank"
                                    rel="noopener noreferrer"
                                    class="text-primary underline-offset-4 hover:underline"
                                    >{{ url }}</a
                                >
                            </li>
                        </ul>
                    </div>

                    <UButton
                        v-if="generation.retry_of_uuid"
                        :to="show(generation.retry_of_uuid)"
                        color="neutral"
                        variant="outline"
                        icon="i-lucide-history"
                        :label="$t('View the generation this retries')"
                    />
                </section>
            </div>

            <aside
                class="space-y-8 xl:sticky xl:top-6 xl:border-l xl:border-muted xl:pl-6"
            >
                <section
                    class="compact-quote"
                    aria-labelledby="compact-quote-heading"
                >
                    <h2 id="compact-quote-heading">
                        {{ $t('Original price estimate') }}
                    </h2>
                    <p class="compact-nominal">
                        <span>{{ $t('Our best estimate') }}</span>
                        <strong
                            >${{
                                displayUserAmount(
                                    generation.quote.estimates.nominal
                                        .user_charge,
                                )
                            }}</strong
                        >
                    </p>
                    <p class="compact-range">
                        {{
                            $t(
                                'Before generating, we expected your final charge to be between',
                            )
                        }}
                        ${{
                            displayUserAmount(
                                generation.quote.estimates.minimum.user_charge,
                            )
                        }}
                        {{ $t('and') }}
                        ${{
                            displayUserAmount(
                                generation.quote.estimates.maximum.user_charge,
                            )
                        }}.
                    </p>
                </section>

                <section
                    v-if="generation.reservation"
                    aria-labelledby="credit-reservation-heading"
                >
                    <h2
                        id="credit-reservation-heading"
                        class="text-sm font-semibold text-highlighted"
                    >
                        {{ $t('Credit reservation') }}
                    </h2>
                    <dl class="mt-4 space-y-4 text-sm">
                        <div class="flex items-center justify-between gap-4">
                            <dt class="text-muted">
                                {{ $t('Maximum hold') }}
                            </dt>
                            <dd class="text-highlighted tabular-nums">
                                ${{
                                    displayUserAmount(
                                        generation.reservation.maximum_amount,
                                    )
                                }}
                            </dd>
                        </div>
                        <div class="flex items-center justify-between gap-4">
                            <dt class="text-muted">{{ $t('State') }}</dt>
                            <dd class="text-highlighted">
                                {{
                                    generation.reservation.state === 'active'
                                        ? $t('Active')
                                        : generation.reservation.state ===
                                            'settled'
                                          ? $t('Settled')
                                          : $t('Released')
                                }}
                            </dd>
                        </div>
                        <div
                            v-if="generation.reservation.actual_amount !== null"
                            class="flex items-center justify-between gap-4"
                        >
                            <dt class="text-muted">
                                {{ $t('Actual charge') }}
                            </dt>
                            <dd class="text-highlighted tabular-nums">
                                ${{
                                    displayUserAmount(
                                        generation.reservation.actual_amount,
                                    )
                                }}
                            </dd>
                        </div>
                    </dl>
                    <p class="mt-4 text-xs leading-5 text-muted">
                        {{
                            generation.reservation.state === 'active'
                                ? $t(
                                      'The maximum remains reserved while the result is queued, processing, delayed or ambiguous.',
                                  )
                                : generation.reservation.state === 'settled'
                                  ? $t(
                                        'Only the actual charge was kept; the remaining hold was released.',
                                    )
                                  : $t(
                                        'The full hold was released because this generation failed.',
                                    )
                        }}
                    </p>
                </section>

                <section aria-labelledby="request-details-heading">
                    <h2
                        id="request-details-heading"
                        class="text-sm font-semibold text-highlighted"
                    >
                        {{ $t('Request details') }}
                    </h2>
                    <dl class="mt-4 space-y-4 text-sm">
                        <div class="flex items-center justify-between gap-4">
                            <dt class="text-muted">{{ $t('Size') }}</dt>
                            <dd class="text-highlighted">
                                {{ generation.size.replace('x', ' × ') }}
                            </dd>
                        </div>
                        <div class="flex items-center justify-between gap-4">
                            <dt class="text-muted">{{ $t('Quality') }}</dt>
                            <dd class="text-highlighted">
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
                            <dt class="text-muted">{{ $t('Submitted') }}</dt>
                            <dd class="mt-1 text-highlighted">
                                {{ formatDate(generation.created_at) }}
                            </dd>
                        </div>
                        <div>
                            <dt class="text-muted">
                                {{ $t('Request accepted') }}
                            </dt>
                            <dd class="mt-1 text-highlighted">
                                {{ formatDate(generation.accepted_at) }}
                            </dd>
                        </div>
                    </dl>
                </section>
            </aside>
        </div>

        <GenerationAdminDiagnostics
            v-if="generation.diagnostics"
            :diagnostics="generation.diagnostics"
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
    border-radius: 0.3rem;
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
