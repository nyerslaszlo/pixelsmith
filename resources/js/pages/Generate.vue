<script setup lang="ts">
import { Head, router, useHttp } from '@inertiajs/vue3';
import { trans } from 'laravel-vue-i18n';
import { computed, onMounted, onUnmounted, ref, watch } from 'vue';
import GenerationQuoteController from '@/actions/App/Http/Controllers/GenerationQuoteController';
import CreditBalancePanel from '@/components/CreditBalancePanel.vue';
import { displayUserAmount } from '@/lib/format';
import { create, store } from '@/routes/generations';
import { store as retryStore } from '@/routes/generations/retry';
import type {
    CreditBalance,
    CreditPack,
    GenerationQuote,
    TokenUsage,
} from '@/types';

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
    creditBalance: CreditBalance;
    creditPack: CreditPack;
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
const quoteRefreshing = ref(false);
const quoteAwaitingRefresh = ref(false);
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
const sizeItems = computed(() =>
    props.sizes.map((size) => {
        const labels: Record<string, string> = {
            '1024x1024': trans('Square'),
            '1536x1024': trans('Landscape'),
            '1024x1536': trans('Portrait'),
        };

        return {
            label: `${labels[size] ?? size} · ${size.replace('x', ' × ')}`,
            value: size,
        };
    }),
);
const promptLength = computed(() => Array.from(quoteRequest.prompt).length);
const quoteProcessing = computed(
    () => quoteRefreshing.value || quoteRequest.processing,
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

function displayCharge(amount: string): string {
    return `$${displayUserAmount(amount)}`;
}

function submitGeneration(): void {
    if (
        !quote.value ||
        quoteAwaitingRefresh.value ||
        quoteProcessing.value ||
        hasQuoteErrors.value ||
        pricingUnavailable.value ||
        !quote.value.affordable ||
        submitting.value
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
            reference_images: quoteRequest.reference_images,
            submission_uuid: submissionUuid.value,
            quote_token: quote.value.quote_token,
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
    quoteAwaitingRefresh.value = true;
    quoteRefreshing.value = true;
    pricingUnavailable.value = false;
    quoteRequest.clearErrors();

    if (quoteRequest.prompt.trim() === '') {
        quote.value = null;
        quoteAwaitingRefresh.value = false;
        quoteRefreshing.value = false;

        return;
    }

    try {
        const response = await quoteRequest.submit(GenerationQuoteController());

        if (requestId === latestRequest) {
            if (response) {
                quote.value = response;
            }

            quoteAwaitingRefresh.value = false;
            quoteRefreshing.value = false;
            pricingUnavailable.value =
                !response && Object.keys(quoteRequest.errors).length === 0;
        }
    } catch {
        if (requestId !== latestRequest) {
            return;
        }

        quoteAwaitingRefresh.value = false;
        quoteRefreshing.value = false;
        pricingUnavailable.value =
            Object.keys(quoteRequest.errors).length === 0;
    }
}

function recoverCredits(): void {
    submissionErrors.value = {};
    void requestQuote();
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
    (values, previousValues) => {
        const promptOnlyChanged =
            values[0] !== previousValues?.[0] &&
            values[1] === previousValues?.[1] &&
            values[2] === previousValues?.[2] &&
            values[3] === previousValues?.[3];

        latestRequest++;
        quoteAwaitingRefresh.value = true;
        quoteRefreshing.value = !promptOnlyChanged;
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

    <div
        class="mx-auto flex w-full max-w-6xl flex-1 flex-col gap-8 p-4 sm:p-6 lg:p-8"
    >
        <header class="space-y-2">
            <h1 class="text-2xl font-semibold tracking-tight text-highlighted">
                {{
                    retryOf
                        ? $t('Retry with a fresh quote')
                        : $t('Generate an image')
                }}
            </h1>
            <p class="max-w-2xl text-sm leading-6 text-muted">
                {{
                    retryOf
                        ? $t(
                              'Review the previous inputs and current pricing before confirming a new generation.',
                          )
                        : $t(
                              'Describe your image, choose the output and review the charge before submitting.',
                          )
                }}
            </p>
        </header>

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

        <CreditBalancePanel
            :balance="creditBalance"
            :pack="creditPack"
            @purchased="recoverCredits"
        />

        <div
            class="grid items-start gap-8 xl:grid-cols-[minmax(0,1fr)_22rem] xl:gap-10"
        >
            <section aria-label="Image request" class="min-w-0 space-y-8">
                <UFormField
                    name="prompt"
                    :label="$t('Prompt')"
                    :description="
                        $t(
                            'Include the subject, setting, style and lighting that matter to you.',
                        )
                    "
                    :error="
                        submissionErrors.prompt ?? quoteRequest.errors.prompt
                    "
                    required
                >
                    <UTextarea
                        v-model="quoteRequest.prompt"
                        :rows="6"
                        :maxlength="4000"
                        :placeholder="
                            $t('A lighthouse on a cliff at dawn, oil painting')
                        "
                        class="w-full"
                    />
                    <template #hint>
                        <span class="text-xs text-muted tabular-nums">
                            {{
                                $t(':count of 4,000 characters', {
                                    count: String(promptLength),
                                })
                            }}
                        </span>
                    </template>
                </UFormField>

                <div class="space-y-5 border-t border-muted pt-6">
                    <h3 class="text-sm font-semibold text-highlighted">
                        {{ $t('Output settings') }}
                    </h3>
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
                                :items="sizeItems"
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
                </div>

                <UFormField
                    name="reference_images"
                    :label="$t('Reference images')"
                    :description="$t('Add up to four HTTP(S) image URLs.')"
                    :hint="$t('Optional')"
                    :error="referenceImagesError"
                    class="border-t border-muted pt-6"
                >
                    <div class="space-y-3">
                        <div
                            v-for="(_, index) in quoteRequest.reference_images"
                            :key="index"
                            class="flex items-center gap-2"
                        >
                            <UInput
                                v-model="quoteRequest.reference_images[index]"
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
            </section>

            <aside
                class="xl:sticky xl:top-6"
                :aria-label="$t('Generation quote')"
            >
                <div
                    class="space-y-6 rounded-lg border border-muted bg-elevated/60 p-5 sm:p-6"
                >
                    <div class="space-y-2">
                        <div class="flex items-center justify-between gap-3">
                            <h2 class="text-sm font-semibold text-highlighted">
                                {{ $t('Estimated charge') }}
                            </h2>
                            <span
                                v-if="quoteProcessing"
                                class="text-xs text-muted"
                                >{{ $t('Updating…') }}</span
                            >
                        </div>
                        <div class="min-h-20" aria-live="polite">
                            <div v-if="quoteProcessing" class="space-y-3 pt-1">
                                <USkeleton
                                    class="h-9 w-44"
                                    aria-hidden="true"
                                />
                                <USkeleton
                                    class="h-4 w-full"
                                    aria-hidden="true"
                                />
                                <span class="sr-only">{{
                                    $t('Updating your estimate')
                                }}</span>
                            </div>
                            <template v-else-if="quote">
                                <p
                                    class="text-3xl font-semibold tracking-tight text-highlighted tabular-nums"
                                >
                                    {{
                                        displayCharge(
                                            quote.estimates.nominal.user_charge,
                                        )
                                    }}
                                </p>
                                <p class="mt-1 text-sm text-muted">
                                    {{
                                        $t('Nominal estimate before generation')
                                    }}
                                </p>
                            </template>
                            <p v-else class="text-sm leading-6 text-muted">
                                {{
                                    $t(
                                        'Enter a prompt to calculate your estimate.',
                                    )
                                }}
                            </p>
                        </div>
                    </div>

                    <dl class="space-y-3 border-t border-muted pt-5 text-sm">
                        <div class="flex items-start justify-between gap-4">
                            <dt class="text-muted">
                                {{ $t('Possible range') }}
                            </dt>
                            <dd
                                class="text-right font-medium text-highlighted tabular-nums"
                            >
                                <template v-if="quote">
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
                                </template>
                                <template v-else>—</template>
                            </dd>
                        </div>
                        <template v-if="quote">
                            <div
                                class="flex items-center justify-between gap-4"
                            >
                                <dt class="text-muted">
                                    {{ $t('Available credits') }}
                                </dt>
                                <dd
                                    class="font-medium text-highlighted tabular-nums"
                                >
                                    {{ displayCharge(quote.available_credits) }}
                                </dd>
                            </div>
                            <div
                                class="flex items-center justify-between gap-4"
                            >
                                <dt class="text-muted">
                                    {{ $t('Already reserved') }}
                                </dt>
                                <dd
                                    class="font-medium text-highlighted tabular-nums"
                                >
                                    {{ displayCharge(quote.reserved_credits) }}
                                </dd>
                            </div>
                            <div
                                class="flex items-center justify-between gap-4"
                            >
                                <dt class="text-muted">
                                    {{ $t('Required maximum') }}
                                </dt>
                                <dd
                                    class="font-medium text-highlighted tabular-nums"
                                >
                                    {{
                                        displayCharge(
                                            quote.required_maximum_credits,
                                        )
                                    }}
                                </dd>
                            </div>
                        </template>
                        <div class="flex items-center justify-between gap-4">
                            <dt class="text-muted">
                                {{ $t('Estimated tokens') }}
                            </dt>
                            <dd
                                class="text-right text-highlighted tabular-nums"
                            >
                                <template v-if="tokenRange">
                                    {{
                                        tokenRange.minimum.toLocaleString(
                                            'en-US',
                                        )
                                    }}
                                    –
                                    {{
                                        tokenRange.maximum.toLocaleString(
                                            'en-US',
                                        )
                                    }}
                                </template>
                                <template v-else>—</template>
                            </dd>
                        </div>
                    </dl>

                    <p class="text-xs leading-5 text-muted">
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
                        :disabled="
                            !quote ||
                            quoteAwaitingRefresh ||
                            quoteProcessing ||
                            hasQuoteErrors ||
                            pricingUnavailable ||
                            (quote && !quote.affordable) ||
                            submitting
                        "
                        :loading="submitting"
                        icon="i-lucide-sparkles"
                        :label="
                            retryOf
                                ? $t('Confirm retry at current price')
                                : $t('Generate image')
                        "
                        size="lg"
                        block
                        @click="submitGeneration"
                    />
                </div>
            </aside>
        </div>
    </div>
</template>
