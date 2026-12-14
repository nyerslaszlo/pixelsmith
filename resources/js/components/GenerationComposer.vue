<script setup lang="ts">
import { computed, onMounted, onUnmounted, ref, watch } from 'vue';
import { router, useHttp } from '@inertiajs/vue3';
import { trans } from 'laravel-vue-i18n';
import GenerationQuoteController from '@/actions/App/Http/Controllers/GenerationQuoteController';
import { useGenerationRetry } from '@/composables/useGenerationRetry';
import { displayUserAmount } from '@/lib/format';
import { store } from '@/routes/generations';
import { store as retryStore } from '@/routes/generations/retry';
import type {
    CreditBalance,
    CreditPack,
    GenerationQuote,
    TokenUsage,
} from '@/types';
import CreditBalancePanel from '@/components/CreditBalancePanel.vue';
import ReferenceImagesField from '@/components/ReferenceImagesField.vue';

type QuoteForm = {
    prompt: string;
    size: string;
    quality: string;
    reference_images: string[];
};

type RetryOf = {
    uuid: string;
    prompt: string;
    size: string;
    quality: string;
    reference_images: string[];
};

/** Preferred quality when it is available in the configured options. */
const DEFAULT_QUALITY = 'medium';

/** Quiet period before a prompt change recalculates the estimate. */
const QUOTE_DEBOUNCE_MS = 500;

/** Maximum prompt length accepted by the quote endpoint. */
const PROMPT_MAX_LENGTH = 4000;

const props = withDefaults(
    defineProps<{
        sizes: string[];
        qualities: string[];
        maximumReferenceImages: number;
        creditBalance: CreditBalance;
        creditPack: CreditPack;
        retryOf?: RetryOf | null;
        compact?: boolean;
    }>(),
    {
        compact: false,
    },
);

const { clearRetryTarget } = useGenerationRetry();

const isPricingUnavailable = ref(false);
const isQuoteAwaitingRefresh = ref(false);
const isQuoteRefreshing = ref(false);
const isSubmitting = ref(false);

const quote = ref<GenerationQuote | null>(null);
const referenceImages = ref<string[]>([
    ...(props.retryOf?.reference_images ?? []),
]);
const submissionUuid = ref(crypto.randomUUID());
const submissionErrors = ref<Record<string, string>>({});

let latestRequest = 0;
let quoteTimer: ReturnType<typeof setTimeout> | null = null;

const qualityItems = computed(() =>
    props.qualities.map((quality) => ({
        label: trans(quality.charAt(0).toUpperCase() + quality.slice(1)),
        value: quality,
    })),
);
const sizeChoices = computed(() =>
    props.sizes.map((size) => {
        const labels: Record<string, string> = {
            '1024x1024': trans('Square'),
            '1536x1024': trans('Landscape'),
            '1024x1536': trans('Portrait'),
        };

        return {
            label: labels[size] ?? size,
            dimensions: size.replace('x', ' × '),
            value: size,
        };
    }),
);
const promptLength = computed(() => Array.from(quoteRequest.prompt).length);
const isQuoteProcessing = computed(
    () => isQuoteRefreshing.value || quoteRequest.processing,
);
const hasQuoteErrors = computed(
    () => Object.keys(quoteRequest.errors).length > 0,
);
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
const tokenRange = computed(() => {
    if (!quote.value) {
        return null;
    }

    const total = (tokens: TokenUsage): number =>
        Object.values(tokens).reduce((sum, count) => sum + count, 0);

    return {
        minimum: total(quote.value.estimates.minimum.tokens),
        maximum: total(quote.value.estimates.maximum.tokens),
    };
});

const quoteRequest = useHttp<QuoteForm, GenerationQuote>({
    prompt: props.retryOf?.prompt ?? '',
    size: props.retryOf?.size ?? props.sizes[0],
    quality:
        props.retryOf?.quality ??
        (props.qualities.includes(DEFAULT_QUALITY)
            ? DEFAULT_QUALITY
            : props.qualities[0]),
    reference_images: [...(props.retryOf?.reference_images ?? [])],
});

const submitGeneration = (): void => {
    if (
        !quote.value ||
        isQuoteAwaitingRefresh.value ||
        isQuoteProcessing.value ||
        hasQuoteErrors.value ||
        isPricingUnavailable.value ||
        !quote.value.affordable ||
        isSubmitting.value
    ) {
        return;
    }

    submissionErrors.value = {};
    router.post(
        props.retryOf ? retryStore.url(props.retryOf.uuid) : store.url(),
        {
            prompt: quoteRequest.prompt,
            size: quoteRequest.size,
            quality: quoteRequest.quality,
            reference_images: [...referenceImages.value],
            submission_uuid: submissionUuid.value,
            quote_token: quote.value.quote_token,
        },
        {
            preserveScroll: true,
            onStart: () => {
                isSubmitting.value = true;
            },
            onError: (errors) => {
                submissionErrors.value = errors;
            },
            onSuccess: () => {
                clearRetryTarget();
                quoteRequest.reset();
                quote.value = null;
                referenceImages.value.splice(0, referenceImages.value.length);
                submissionUuid.value = crypto.randomUUID();
            },
            onFinish: () => {
                isSubmitting.value = false;
            },
        },
    );
};

const requestQuote = async (): Promise<void> => {
    const requestId = ++latestRequest;
    isQuoteAwaitingRefresh.value = true;
    isQuoteRefreshing.value = true;
    isPricingUnavailable.value = false;
    quoteRequest.clearErrors();

    if (quoteRequest.prompt.trim() === '') {
        quote.value = null;
        isQuoteAwaitingRefresh.value = false;
        isQuoteRefreshing.value = false;

        return;
    }

    try {
        const response = await quoteRequest.submit(GenerationQuoteController());

        if (requestId === latestRequest) {
            if (response) {
                quote.value = response;
            }

            isQuoteAwaitingRefresh.value = false;
            isQuoteRefreshing.value = false;
            isPricingUnavailable.value =
                !response && Object.keys(quoteRequest.errors).length === 0;
        }
    } catch {
        if (requestId !== latestRequest) {
            return;
        }

        isQuoteAwaitingRefresh.value = false;
        isQuoteRefreshing.value = false;
        isPricingUnavailable.value =
            Object.keys(quoteRequest.errors).length === 0;
    }
};

const handleRecoverCredits = (): void => {
    submissionErrors.value = {};
    void requestQuote();
};

const scheduleQuote = (): void => {
    if (quoteTimer) {
        clearTimeout(quoteTimer);
    }

    quoteTimer = setTimeout(() => {
        quoteTimer = null;
        void requestQuote();
    }, QUOTE_DEBOUNCE_MS);
};

const displayCharge = (amount: string): string => {
    return `$${displayUserAmount(amount)}`;
};

onMounted(() => void requestQuote());

onUnmounted(() => {
    latestRequest++;
    quoteRequest.cancel();

    if (quoteTimer) {
        clearTimeout(quoteTimer);
    }
});

watch(
    () => [
        quoteRequest.prompt,
        quoteRequest.size,
        quoteRequest.quality,
        referenceImages.value,
    ],
    (values, previousValues) => {
        const promptOnlyChanged =
            values[0] !== previousValues?.[0] &&
            values[1] === previousValues?.[1] &&
            values[2] === previousValues?.[2] &&
            values[3] === previousValues?.[3];

        latestRequest++;
        isQuoteAwaitingRefresh.value = true;
        isQuoteRefreshing.value = !promptOnlyChanged;
        isPricingUnavailable.value = false;
        submissionErrors.value = {};
        submissionUuid.value = crypto.randomUUID();
        quoteRequest.reference_images = [...referenceImages.value];
        quoteRequest.cancel();
        scheduleQuote();
    },
    { deep: true },
);

watch(
    () => props.retryOf,
    (retry) => {
        if (!retry) {
            return;
        }

        quoteRequest.prompt = retry.prompt;
        quoteRequest.size = retry.size;
        quoteRequest.quality = retry.quality;
        referenceImages.value = [...retry.reference_images];
        quote.value = null;
        submissionUuid.value = crypto.randomUUID();
        void requestQuote();
    },
    { immediate: true },
);
</script>

<template>
    <div class="flex flex-col" :class="compact ? 'h-full min-h-0' : 'gap-6'">
        <div
            :class="
                compact
                    ? 'flex min-h-0 flex-1 [scrollbar-gutter:stable] flex-col gap-6 overflow-y-auto pe-3 pb-4'
                    : 'contents'
            "
        >
            <CreditBalancePanel
                :balance="creditBalance"
                :pack="creditPack"
                :compact="compact"
                @purchased="handleRecoverCredits"
            />

            <UFormField
                name="prompt"
                :label="$t('Prompt')"
                :description="
                    compact
                        ? undefined
                        : $t(
                              'Include the subject, setting, style and lighting that matter to you.',
                          )
                "
                :error="submissionErrors.prompt ?? quoteRequest.errors.prompt"
                required
            >
                <UTextarea
                    v-model="quoteRequest.prompt"
                    :rows="compact ? 4 : 6"
                    :maxlength="PROMPT_MAX_LENGTH"
                    :placeholder="
                        $t('A lighthouse on a cliff at dawn, oil painting')
                    "
                    :ui="{
                        base: 'max-h-80',
                    }"
                    class="w-full"
                />
                <template #hint>
                    <span class="text-xs text-muted tabular-nums">
                        {{
                            $t(':count of :limit characters', {
                                count: String(promptLength),
                                limit: PROMPT_MAX_LENGTH.toLocaleString(
                                    'en-US',
                                ),
                            })
                        }}
                    </span>
                </template>
            </UFormField>

            <div class="grid gap-3" :class="compact ? '' : 'grid-cols-2'">
                <UFormField
                    name="size"
                    :label="$t('Size')"
                    :error="submissionErrors.size ?? quoteRequest.errors.size"
                    required
                >
                    <div
                        role="radiogroup"
                        :aria-label="$t('Size')"
                        class="flex gap-1.5"
                    >
                        <label
                            v-for="choice in sizeChoices"
                            :key="choice.value"
                            class="flex flex-1 cursor-pointer flex-col items-center rounded-full border px-1.5 py-1 text-center transition-colors focus-within:outline-3 focus-within:outline-primary/25"
                            :class="
                                quoteRequest.size === choice.value
                                    ? 'border-primary bg-primary text-inverted'
                                    : 'border-muted text-muted hover:border-accented hover:text-default'
                            "
                        >
                            <input
                                v-model="quoteRequest.size"
                                type="radio"
                                name="size"
                                :value="choice.value"
                                class="sr-only"
                            />
                            <span class="text-[11px] font-medium">{{
                                choice.label
                            }}</span>
                            <span class="text-[9px] tabular-nums opacity-70">{{
                                choice.dimensions
                            }}</span>
                        </label>
                    </div>
                </UFormField>

                <UFormField
                    name="quality"
                    :label="$t('Quality')"
                    :error="
                        submissionErrors.quality ?? quoteRequest.errors.quality
                    "
                    required
                >
                    <div
                        role="radiogroup"
                        :aria-label="$t('Quality')"
                        class="flex gap-1.5"
                    >
                        <label
                            v-for="quality in qualityItems"
                            :key="quality.value"
                            class="flex-1 cursor-pointer rounded-full border px-2 py-1 text-center text-[11px] font-medium transition-colors focus-within:outline-3 focus-within:outline-primary/25"
                            :class="
                                quoteRequest.quality === quality.value
                                    ? 'border-primary bg-primary text-inverted'
                                    : 'border-muted text-muted hover:border-accented hover:text-default'
                            "
                        >
                            <input
                                v-model="quoteRequest.quality"
                                type="radio"
                                name="quality"
                                :value="quality.value"
                                class="sr-only"
                            />
                            {{ quality.label }}
                        </label>
                    </div>
                </UFormField>
            </div>

            <ReferenceImagesField
                v-model="referenceImages"
                :maximum="maximumReferenceImages"
                :error="referenceImagesError"
                :compact="compact"
            />

            <section
                :aria-label="$t('Generation quote')"
                class="space-y-4 border-t border-muted pt-5"
            >
                <div class="flex items-start justify-between gap-3">
                    <div aria-live="polite" class="min-h-12 flex-1">
                        <div v-if="isQuoteProcessing" class="space-y-3">
                            <USkeleton aria-hidden="true" class="h-8 w-40" />
                            <USkeleton aria-hidden="true" class="h-3 w-full" />
                            <span class="sr-only">{{
                                $t('Updating your estimate')
                            }}</span>
                        </div>
                        <p
                            v-else-if="quote"
                            class="text-2xl font-semibold tracking-tight text-highlighted tabular-nums"
                        >
                            ~{{
                                displayCharge(
                                    quote.estimates.nominal.user_charge,
                                )
                            }}
                            {{ $t('credits') }}
                        </p>
                        <p v-else class="text-sm leading-6 text-muted">
                            {{
                                $t('Enter a prompt to calculate your estimate.')
                            }}
                        </p>
                    </div>
                    <span
                        v-if="isQuoteProcessing"
                        class="pt-2 text-xs text-muted"
                    >
                        {{ $t('Updating…') }}
                    </span>
                </div>

                <dl
                    v-if="quote"
                    class="space-y-2 border-t border-muted pt-4 text-xs"
                >
                    <div class="flex items-start justify-between gap-4">
                        <dt class="text-muted">
                            {{ $t('Estimated charge') }}
                        </dt>
                        <dd
                            class="text-right font-medium text-highlighted tabular-nums"
                        >
                            {{
                                displayCharge(
                                    quote.estimates.minimum.user_charge,
                                )
                            }}
                            –
                            {{
                                displayCharge(
                                    quote.estimates.maximum.user_charge,
                                )
                            }}
                        </dd>
                    </div>
                    <div
                        v-if="!compact"
                        class="flex items-center justify-between gap-4"
                    >
                        <dt class="text-muted">
                            {{ $t('Available credits') }}
                        </dt>
                        <dd class="font-medium text-highlighted tabular-nums">
                            {{ displayCharge(quote.available_credits) }}
                        </dd>
                    </div>
                    <div
                        v-if="quote.reserved_credits !== '0.000000000'"
                        class="flex items-center justify-between gap-4"
                    >
                        <dt class="text-muted">
                            {{ $t('Already reserved') }}
                        </dt>
                        <dd class="font-medium text-highlighted tabular-nums">
                            {{ displayCharge(quote.reserved_credits) }}
                        </dd>
                    </div>
                    <div
                        v-if="!compact"
                        class="flex items-center justify-between gap-4"
                    >
                        <dt class="text-muted">
                            {{ $t('Required maximum') }}
                        </dt>
                        <dd class="font-medium text-highlighted tabular-nums">
                            {{ displayCharge(quote.required_maximum_credits) }}
                        </dd>
                    </div>
                    <div class="flex items-center justify-between gap-4">
                        <dt class="text-muted">
                            {{ $t('Estimated tokens') }}
                        </dt>
                        <dd class="text-right text-highlighted tabular-nums">
                            <template v-if="tokenRange">
                                {{ tokenRange.minimum.toLocaleString('en-US') }}
                                –
                                {{ tokenRange.maximum.toLocaleString('en-US') }}
                            </template>
                            <template v-else>—</template>
                        </dd>
                    </div>
                </dl>

                <p v-if="!compact" class="text-xs leading-5 text-muted">
                    {{
                        $t(
                            'The final charge uses actual token usage and the rates locked at submission. Failed generations cost nothing.',
                        )
                    }}
                </p>

                <UAlert
                    v-if="quote && !quote.affordable"
                    color="warning"
                    variant="soft"
                    icon="i-lucide-wallet-cards"
                    :title="$t('Not enough available credits')"
                    :description="
                        $t(
                            'This request reserves its maximum estimate of :required, but only :available is available. Buy credits or adjust the request, then obtain a fresh quote.',
                            {
                                required: displayCharge(
                                    quote.required_maximum_credits,
                                ),
                                available: displayCharge(
                                    quote.available_credits,
                                ),
                            },
                        )
                    "
                />

                <UAlert
                    v-if="isPricingUnavailable"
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

                <UAlert
                    v-if="hasQuoteErrors && quote"
                    color="warning"
                    variant="soft"
                    icon="i-lucide-circle-alert"
                    :title="$t('Update the highlighted fields')"
                    :description="
                        $t(
                            'Your estimate will refresh when the request is valid.',
                        )
                    "
                />

                <UAlert
                    v-if="submissionErrors.submission"
                    color="error"
                    variant="soft"
                    icon="i-lucide-circle-alert"
                    :title="$t('Generation not submitted')"
                    :description="submissionErrors.submission"
                />
            </section>
        </div>

        <div
            :class="
                compact
                    ? '-mx-4 shrink-0 space-y-2 border-t border-muted bg-default px-4 pt-3 pb-3'
                    : 'space-y-2'
            "
        >
            <UButton
                v-if="isPricingUnavailable"
                icon="i-lucide-refresh-cw"
                color="neutral"
                variant="outline"
                :loading="isQuoteProcessing"
                :label="$t('Try pricing again')"
                block
                @click="requestQuote"
            />

            <UButton
                :disabled="
                    !quote ||
                    isQuoteAwaitingRefresh ||
                    isQuoteProcessing ||
                    hasQuoteErrors ||
                    isPricingUnavailable ||
                    (quote && !quote.affordable) ||
                    isSubmitting
                "
                :loading="isSubmitting"
                icon="i-lucide-sparkles"
                :label="retryOf ? $t('Retry generation') : $t('Generate image')"
                size="lg"
                block
                @click="submitGeneration"
            />
        </div>
    </div>
</template>
