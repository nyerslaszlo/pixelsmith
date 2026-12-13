<script setup lang="ts">
import { Head, router, useHttp } from '@inertiajs/vue3';
import { trans } from 'laravel-vue-i18n';
import { computed, onMounted, onUnmounted, ref, watch } from 'vue';
import GenerationQuoteController from '@/actions/App/Http/Controllers/GenerationQuoteController';
import Heading from '@/components/Heading.vue';
import { create, store } from '@/routes/generations';
import { store as retryStore } from '@/routes/generations/retry';
import type { GenerationQuote } from '@/types';

type QuoteForm = {
    prompt: string;
    size: string;
    quality: string;
    reference_images: string[];
};

const props = defineProps<{
    sizes: string[];
    qualities: string[];
    maximumReferenceImages: number;
    retryOf?: {
        uuid: string;
        prompt: string;
        size: string;
        quality: string;
        reference_images: string[];
    };
}>();

defineOptions({
    layout: {
        breadcrumbs: [
            {
                title: trans('Generate'),
                href: create(),
            },
        ],
    },
});

const quoteRequest = useHttp<QuoteForm, GenerationQuote>({
    prompt: props.retryOf?.prompt ?? '',
    size: props.retryOf?.size ?? props.sizes[0],
    quality: props.retryOf?.quality ?? props.qualities[1],
    reference_images: [...(props.retryOf?.reference_images ?? [])],
});
const quote = ref<GenerationQuote | null>(null);
const pricingUnavailable = ref(false);
const submitting = ref(false);
const submissionUuid = ref(crypto.randomUUID());
const submissionErrors = ref<Record<string, string>>({});
let latestRequest = 0;

const qualityItems = computed(() =>
    props.qualities.map((quality) => ({
        label: trans(quality.charAt(0).toUpperCase() + quality.slice(1)),
        value: quality,
    })),
);
const promptLength = computed(() => Array.from(quoteRequest.prompt).length);
const quoteProcessing = computed(() => quoteRequest.processing);
const referenceImagesError = computed(() => {
    const errors = quoteRequest.errors as Record<string, string>;
    const nestedError = Object.entries(errors).find(([name]) =>
        name.startsWith('reference_images.'),
    );

    return (
        submissionErrors.value.reference_images ??
        errors.reference_images ??
        nestedError?.[1]
    );
});
const estimateRows = computed(() => {
    if (!quote.value) {
        return [];
    }

    return [
        {
            key: 'minimum',
            label: trans('Minimum'),
            description: trans('Lowest expected token usage'),
            estimate: quote.value.estimates.minimum,
        },
        {
            key: 'nominal',
            label: trans('Nominal'),
            description: trans('Expected token usage'),
            estimate: quote.value.estimates.nominal,
        },
        {
            key: 'maximum',
            label: trans('Maximum'),
            description: trans('Highest expected token usage'),
            estimate: quote.value.estimates.maximum,
        },
    ];
});

function displayDecimal(amount: string): string {
    return amount.includes('.')
        ? amount.replace(/0+$/, '').replace(/\.$/, '')
        : amount;
}

function displayCharge(amount: string): string {
    return `$${displayDecimal(amount)}`;
}

function submitGeneration(): void {
    if (!quote.value || submitting.value) {
        return;
    }

    submissionErrors.value = {};
    router.post(
        props.retryOf ? retryStore.url(props.retryOf.uuid) : store.url(),
        {
            prompt: quoteRequest.prompt,
            size: quoteRequest.size,
            quality: quoteRequest.quality,
            reference_images: quoteRequest.reference_images,
            submission_uuid: submissionUuid.value,
        },
        {
            preserveScroll: true,
            onStart: () => {
                submitting.value = true;
            },
            onError: (errors) => {
                submissionErrors.value = errors;
            },
            onFinish: () => {
                submitting.value = false;
            },
        },
    );
}

async function requestQuote(): Promise<void> {
    const requestId = ++latestRequest;
    pricingUnavailable.value = false;
    quoteRequest.clearErrors();

    if (quoteRequest.prompt.trim() === '') {
        quote.value = null;

        return;
    }

    try {
        const response = await quoteRequest.submit(GenerationQuoteController());

        if (requestId === latestRequest) {
            quote.value = response ?? null;
        }
    } catch {
        if (requestId !== latestRequest) {
            return;
        }

        quote.value = null;
        pricingUnavailable.value =
            Object.keys(quoteRequest.errors).length === 0;
    }
}

let quoteTimer: ReturnType<typeof setTimeout> | null = null;

function scheduleQuote(): void {
    if (quoteTimer) {
        clearTimeout(quoteTimer);
    }

    quoteTimer = setTimeout(() => {
        quoteTimer = null;
        void requestQuote();
    }, 500);
}

watch(
    () => [
        quoteRequest.prompt,
        quoteRequest.size,
        quoteRequest.quality,
        quoteRequest.reference_images,
    ],
    () => {
        latestRequest++;
        quote.value = null;
        pricingUnavailable.value = false;
        submissionErrors.value = {};
        submissionUuid.value = crypto.randomUUID();
        quoteRequest.cancel();
        scheduleQuote();
    },
    { deep: true },
);

onMounted(() => void requestQuote());
onUnmounted(() => {
    latestRequest++;
    quoteRequest.cancel();
    if (quoteTimer) {
        clearTimeout(quoteTimer);
    }
});
</script>

<template>
    <Head :title="$t('Generate')" />

    <div class="flex flex-1 flex-col gap-6 p-4 sm:p-6">
        <UPageHeader
            :title="
                retryOf
                    ? $t('Retry with a fresh quote')
                    : $t('Generate an image')
            "
            :description="
                retryOf
                    ? $t(
                          'Review the previous inputs and current pricing before confirming a new generation.',
                      )
                    : $t(
                          'Configure your request and review the server-calculated charge before you submit.',
                      )
            "
        />

        <UAlert
            v-if="retryOf"
            color="info"
            variant="soft"
            icon="i-lucide-history"
            :title="$t('This creates a linked new generation')"
            :description="
                $t(
                    'The failed generation, its quote, charges and event history will remain unchanged. A fresh idempotency identity will be used when you explicitly confirm below.',
                )
            "
        />

        <div class="grid items-start gap-6 xl:grid-cols-[minmax(0,1fr)_24rem]">
            <UCard>
                <div class="space-y-6">
                    <Heading
                        variant="small"
                        title="Image request"
                        description="Describe the image you want, then choose its dimensions and quality."
                    />

                    <UFormField
                        name="prompt"
                        :label="$t('Prompt')"
                        :description="
                            $t(
                                'Include the subject, setting, style and lighting that matter to you.',
                            )
                        "
                        :error="
                            submissionErrors.prompt ??
                            quoteRequest.errors.prompt
                        "
                        required
                    >
                        <UTextarea
                            v-model="quoteRequest.prompt"
                            :rows="7"
                            :maxlength="4000"
                            :placeholder="
                                $t(
                                    'A lighthouse on a cliff at dawn, oil painting',
                                )
                            "
                            class="w-full"
                        />
                        <template #hint>
                            <span class="text-xs text-muted">
                                {{
                                    $t(':count of 4,000 characters', {
                                        count: String(promptLength),
                                    })
                                }}
                            </span>
                        </template>
                    </UFormField>

                    <div class="grid gap-5 sm:grid-cols-2">
                        <UFormField
                            name="size"
                            :label="$t('Size')"
                            :error="
                                submissionErrors.size ??
                                quoteRequest.errors.size
                            "
                            required
                        >
                            <USelect
                                v-model="quoteRequest.size"
                                :items="sizes"
                                class="w-full"
                            />
                        </UFormField>

                        <UFormField
                            name="quality"
                            :label="$t('Quality')"
                            :error="
                                submissionErrors.quality ??
                                quoteRequest.errors.quality
                            "
                            required
                        >
                            <USelect
                                v-model="quoteRequest.quality"
                                :items="qualityItems"
                                class="w-full"
                            />
                        </UFormField>
                    </div>

                    <UFormField
                        name="reference_images"
                        :label="$t('Reference images')"
                        :description="$t('Add up to four HTTP(S) image URLs.')"
                        :hint="$t('Optional')"
                        :error="referenceImagesError"
                    >
                        <div class="space-y-3">
                            <div
                                v-for="(
                                    _, index
                                ) in quoteRequest.reference_images"
                                :key="index"
                                class="flex items-center gap-2"
                            >
                                <UInput
                                    v-model="
                                        quoteRequest.reference_images[index]
                                    "
                                    type="url"
                                    :placeholder="
                                        $t('https://example.com/image.png')
                                    "
                                    :aria-label="
                                        $t('Reference image :number', {
                                            number: String(index + 1),
                                        })
                                    "
                                    class="w-full"
                                />
                                <UButton
                                    icon="i-lucide-x"
                                    color="neutral"
                                    variant="ghost"
                                    :aria-label="
                                        $t('Remove reference image :number', {
                                            number: String(index + 1),
                                        })
                                    "
                                    @click="
                                        quoteRequest.reference_images.splice(
                                            index,
                                            1,
                                        )
                                    "
                                />
                            </div>

                            <UButton
                                v-if="
                                    quoteRequest.reference_images.length <
                                    maximumReferenceImages
                                "
                                icon="i-lucide-plus"
                                color="neutral"
                                variant="outline"
                                :label="$t('Add reference image')"
                                @click="quoteRequest.reference_images.push('')"
                            />
                        </div>
                    </UFormField>
                </div>
            </UCard>

            <UCard class="xl:sticky xl:top-6">
                <div class="space-y-6">
                    <Heading
                        variant="small"
                        title="Your estimate"
                        description="Current Pixelforge rates and the global markup are snapshotted with every quote."
                    />

                    <div
                        v-if="quoteProcessing && !quote"
                        class="space-y-4"
                        :aria-label="$t('Calculating your estimate')"
                    >
                        <USkeleton class="h-20 w-full" />
                        <USkeleton class="h-20 w-full" />
                        <USkeleton class="h-20 w-full" />
                    </div>

                    <UAlert
                        v-if="pricingUnavailable"
                        color="error"
                        variant="soft"
                        icon="i-lucide-cloud-off"
                        :title="$t('Pricing is unavailable')"
                        :description="
                            $t(
                                'We could not obtain current pricing. Your request is still here; try again when you are ready.',
                            )
                        "
                    />

                    <dl v-if="quote" class="divide-y divide-muted">
                        <div
                            v-for="row in estimateRows"
                            :key="row.key"
                            class="grid grid-cols-[1fr_auto] gap-x-4 gap-y-1 py-4 first:pt-0 last:pb-0"
                        >
                            <div>
                                <dt class="font-medium text-highlighted">
                                    {{ row.label }}
                                </dt>
                                <dd class="text-xs text-muted">
                                    {{ row.description }}
                                </dd>
                            </div>
                            <dd
                                class="text-right font-mono text-lg font-semibold tracking-tight text-highlighted tabular-nums"
                                :class="{
                                    'text-2xl text-primary':
                                        row.key === 'nominal',
                                }"
                            >
                                {{ displayCharge(row.estimate.user_charge) }}
                            </dd>
                            <dd
                                class="col-span-2 text-right text-xs text-muted"
                            >
                                {{
                                    $t('Provider cost: :cost USD', {
                                        cost: displayDecimal(
                                            row.estimate.provider_cost,
                                        ),
                                    })
                                }}
                            </dd>
                        </div>
                    </dl>

                    <div v-if="quote" class="space-y-2 text-sm text-muted">
                        <p>
                            {{
                                $t('Includes a global markup of :markup%.', {
                                    markup: displayDecimal(
                                        quote.markup_percentage,
                                    ),
                                })
                            }}
                        </p>
                        <p>
                            {{
                                $t(
                                    'The final charge uses actual token usage and the rates locked at submission.',
                                )
                            }}
                        </p>
                    </div>

                    <UAlert
                        v-if="submissionErrors.submission"
                        color="error"
                        variant="soft"
                        icon="i-lucide-circle-alert"
                        :title="$t('Generation not submitted')"
                        :description="submissionErrors.submission"
                    />

                    <UButton
                        v-if="pricingUnavailable"
                        icon="i-lucide-refresh-cw"
                        color="neutral"
                        variant="outline"
                        :loading="quoteProcessing"
                        :label="$t('Try pricing again')"
                        block
                        @click="requestQuote"
                    />

                    <UButton
                        :disabled="!quote || submitting"
                        :loading="submitting"
                        icon="i-lucide-sparkles"
                        :label="
                            retryOf
                                ? $t('Confirm retry at current price')
                                : $t('Generate image')
                        "
                        block
                        @click="submitGeneration"
                    />
                </div>
            </UCard>
        </div>
    </div>
</template>
