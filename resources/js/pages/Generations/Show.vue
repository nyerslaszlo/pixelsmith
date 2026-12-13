<script setup lang="ts">
import { Head, setLayoutProps } from '@inertiajs/vue3';
import { trans } from 'laravel-vue-i18n';
import { computed } from 'vue';
import { index, show } from '@/routes/generations';
import { create as retry } from '@/routes/generations/retry';
import type { Generation, GenerationStatus, WebhookReceipt } from '@/types';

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

const webhookSections = computed(() => {
    const diagnostics = props.generation.diagnostics;

    if (!diagnostics) return [];

    const sections = [
        {
            key: 'associated',
            title: trans('Webhook receipts'),
            receipts: diagnostics.webhook_events,
        },
    ];

    if (diagnostics.unmatched_webhook_events.length) {
        sections.push({
            key: 'unmatched',
            title: trans('Unmatched webhook receipts'),
            receipts: diagnostics.unmatched_webhook_events,
        });
    }

    return sections;
});

const failureCopy = computed(() => {
    const failure = props.generation.failure;

    if (!failure) return null;

    if (failure.type === 'ambiguous') {
        return {
            title: trans('The provider outcome is not yet known'),
            description:
                props.generation.job?.status === 'pending'
                    ? trans(
                          'The provider response was uncertain. A retry is scheduled with the original request, so no duplicate generation will be created.',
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
                'The provider could not accept this request. Try again later or contact support if the problem continues. No charge applies.',
        },
        content_policy: {
            title: 'The request was not accepted',
            description:
                'Revise the prompt and reference images to comply with the provider content policy, then obtain a fresh quote. No charge applies.',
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
            title: 'The provider is temporarily unable to accept this request',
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

function receiptColor(
    receipt: WebhookReceipt,
): 'success' | 'error' | 'warning' {
    if (receipt.processing_state === 'processed') return 'success';
    if (receipt.processing_state === 'terminal_conflict') return 'error';

    return 'warning';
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
            <div class="flex flex-wrap items-center gap-2">
                <UButton
                    v-if="generation.can_retry"
                    :to="retry(generation.uuid)"
                    icon="i-lucide-refresh-cw"
                    :label="$t('Retry with a fresh quote')"
                />
                <UButton
                    :to="index()"
                    color="neutral"
                    variant="outline"
                    icon="i-lucide-arrow-left"
                    :label="$t('Back to History')"
                />
            </div>
        </div>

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
                    'Pixelforge has not returned a final result yet. Your request is still being checked automatically; check back later and do not create a duplicate request.',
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
            :title="failureCopy?.title"
            :description="failureCopy?.description"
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
                                        $t('Background job: :status', {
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

        <UCard v-if="generation.diagnostics" class="border-warning/40">
            <div class="space-y-6">
                <div>
                    <h2 class="font-semibold text-highlighted">
                        {{ $t('Administrator diagnostics') }}
                    </h2>
                    <p class="mt-1 text-sm text-muted">
                        {{
                            $t(
                                'Sanitized provider and queue details. Raw provider messages, payloads, credentials and signatures are never included.',
                            )
                        }}
                    </p>
                </div>

                <dl class="grid gap-4 text-sm sm:grid-cols-2 xl:grid-cols-4">
                    <div>
                        <dt class="font-medium text-highlighted">
                            {{ $t('Owner') }}
                        </dt>
                        <dd class="mt-1 text-muted">
                            {{ generation.diagnostics.owner.name }}
                        </dd>
                        <dd class="text-muted">
                            {{ generation.diagnostics.owner.email }}
                        </dd>
                    </div>
                    <div>
                        <dt class="font-medium text-highlighted">
                            {{ $t('Provider generation ID') }}
                        </dt>
                        <dd class="mt-1 font-mono break-all text-muted">
                            {{ generation.diagnostics.provider_id ?? '—' }}
                        </dd>
                    </div>
                    <div>
                        <dt class="font-medium text-highlighted">
                            {{ $t('Provider error code') }}
                        </dt>
                        <dd class="mt-1 font-mono break-all text-muted">
                            {{
                                generation.diagnostics.provider_error_code ??
                                '—'
                            }}
                        </dd>
                    </div>
                    <div>
                        <dt class="font-medium text-highlighted">
                            {{ $t('Background jobs') }}
                        </dt>
                        <dd class="mt-1 text-muted">
                            {{ generation.diagnostics.jobs.length }}
                        </dd>
                    </div>
                </dl>

                <ol class="space-y-4">
                    <li
                        v-for="(job, jobIndex) in generation.diagnostics.jobs"
                        :key="`${job.type}-${jobIndex}`"
                        class="space-y-4 rounded-lg border border-muted p-4"
                    >
                        <div class="flex flex-wrap items-center gap-2">
                            <UBadge
                                color="neutral"
                                variant="subtle"
                                :label="
                                    $t(
                                        job.type === 'submission'
                                            ? 'Submission'
                                            : 'Reconciliation',
                                    )
                                "
                            />
                            <UBadge
                                :color="
                                    job.status === 'failed'
                                        ? 'error'
                                        : job.status === 'completed'
                                          ? 'success'
                                          : 'info'
                                "
                                variant="subtle"
                                :label="
                                    $t(
                                        job.status.charAt(0).toUpperCase() +
                                            job.status.slice(1),
                                    )
                                "
                            />
                            <span class="text-sm text-muted">
                                {{
                                    $t('Provider attempts: :count', {
                                        count: String(job.attempts),
                                    })
                                }}
                            </span>
                        </div>

                        <p v-if="job.progress" class="text-sm text-muted">
                            {{ job.progress }}
                        </p>

                        <div
                            v-if="job.failure_code || job.failure_message"
                            class="space-y-1"
                        >
                            <p
                                v-if="job.failure_code"
                                class="font-mono text-sm break-all text-highlighted"
                            >
                                {{ job.failure_code }}
                            </p>
                            <p
                                v-if="job.failure_message"
                                class="text-sm text-muted"
                            >
                                {{ job.failure_message }}
                            </p>
                        </div>

                        <dl
                            class="grid gap-4 text-sm sm:grid-cols-2 xl:grid-cols-3"
                        >
                            <div>
                                <dt class="font-medium text-highlighted">
                                    {{ $t('Queue UUID') }}
                                </dt>
                                <dd class="mt-1 font-mono break-all text-muted">
                                    {{ job.queue_uuid ?? '—' }}
                                </dd>
                            </div>
                            <div>
                                <dt class="font-medium text-highlighted">
                                    {{ $t('Queued') }}
                                </dt>
                                <dd class="mt-1 text-muted">
                                    {{ formatDate(job.queued_at) }}
                                </dd>
                            </div>
                            <div>
                                <dt class="font-medium text-highlighted">
                                    {{ $t('Next available') }}
                                </dt>
                                <dd class="mt-1 text-muted">
                                    {{ formatDate(job.available_at) }}
                                </dd>
                            </div>
                            <div>
                                <dt class="font-medium text-highlighted">
                                    {{ $t('Started') }}
                                </dt>
                                <dd class="mt-1 text-muted">
                                    {{ formatDate(job.started_at) }}
                                </dd>
                            </div>
                            <div>
                                <dt class="font-medium text-highlighted">
                                    {{ $t('Last provider attempt') }}
                                </dt>
                                <dd class="mt-1 text-muted">
                                    {{ formatDate(job.last_attempt_at) }}
                                </dd>
                            </div>
                            <div>
                                <dt class="font-medium text-highlighted">
                                    {{ $t('Finished') }}
                                </dt>
                                <dd class="mt-1 text-muted">
                                    {{ formatDate(job.finished_at) }}
                                </dd>
                            </div>
                            <div>
                                <dt class="font-medium text-highlighted">
                                    {{ $t('Failed at') }}
                                </dt>
                                <dd class="mt-1 text-muted">
                                    {{ formatDate(job.failed_at) }}
                                </dd>
                            </div>
                        </dl>
                    </li>
                </ol>

                <section
                    v-for="section in webhookSections"
                    :key="section.key"
                    class="space-y-4"
                >
                    <h3 class="font-semibold text-highlighted">
                        {{ section.title }}
                    </h3>
                    <ol v-if="section.receipts.length" class="space-y-4">
                        <li
                            v-for="receipt in section.receipts"
                            :key="receipt.id"
                            class="space-y-3 rounded-lg border border-muted p-4"
                        >
                            <div
                                class="flex flex-wrap items-center justify-between gap-2"
                            >
                                <span
                                    class="text-sm font-medium text-highlighted"
                                >
                                    {{ receipt.type }}
                                </span>
                                <UBadge
                                    :color="receiptColor(receipt)"
                                    variant="subtle"
                                    :label="receipt.processing_state"
                                />
                            </div>
                            <p class="font-mono text-xs break-all text-muted">
                                {{ receipt.provider_event_id }}
                            </p>
                            <dl
                                class="grid gap-4 text-sm sm:grid-cols-2 xl:grid-cols-3"
                            >
                                <div>
                                    <dt class="font-medium text-highlighted">
                                        {{ $t('Delivery attempt') }}
                                    </dt>
                                    <dd class="mt-1 text-muted">
                                        {{ receipt.delivery_attempt ?? '—' }}
                                    </dd>
                                </div>
                                <div>
                                    <dt class="font-medium text-highlighted">
                                        {{ $t('Received') }}
                                    </dt>
                                    <dd class="mt-1 text-muted">
                                        {{ formatDate(receipt.received_at) }}
                                    </dd>
                                </div>
                                <div>
                                    <dt class="font-medium text-highlighted">
                                        {{ $t('Processed') }}
                                    </dt>
                                    <dd class="mt-1 text-muted">
                                        {{ formatDate(receipt.processed_at) }}
                                    </dd>
                                </div>
                            </dl>
                            <p
                                v-if="receipt.processing_error"
                                class="text-sm text-error"
                            >
                                {{ receipt.processing_error }}
                            </p>
                        </li>
                    </ol>
                    <p v-else class="text-sm text-muted">
                        {{ $t('No webhook receipts recorded.') }}
                    </p>
                </section>
            </div>
        </UCard>
    </div>
</template>
