<script setup lang="ts">
import { Head, setLayoutProps, usePage } from '@inertiajs/vue3';
import { trans } from 'laravel-vue-i18n';
import { computed } from 'vue';
import GenerationAdminDiagnostics from '@/components/GenerationAdminDiagnostics.vue';
import GenerationChargeStatus from '@/components/GenerationChargeStatus.vue';
import GenerationQuoteSnapshot from '@/components/GenerationQuoteSnapshot.vue';
import GenerationStatusBadges from '@/components/GenerationStatusBadges.vue';
import { useGenerationLiveProps } from '@/composables/useGenerationLiveProps';
import { formatDate } from '@/lib/format';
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
            <GenerationStatusBadges
                :status="generation.status"
                :stalled="generation.stalled"
            />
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
                <GenerationQuoteSnapshot :quote="generation.quote" />
                <GenerationChargeStatus :generation="generation" />
            </div>
        </div>

        <GenerationAdminDiagnostics
            v-if="generation.diagnostics"
            :diagnostics="generation.diagnostics"
        />
    </div>
</template>
