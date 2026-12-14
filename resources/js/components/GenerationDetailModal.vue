<script setup lang="ts">
import { computed, ref, watch } from 'vue';
import { useHttp, usePage } from '@inertiajs/vue3';
import { displayUserAmount, formatDate } from '@/lib/format';
import { diagnostics as diagnosticsRoute } from '@/routes/generations';
import type { Generation, GenerationDiagnostics } from '@/types';
import GenerationAdminDiagnostics from '@/components/GenerationAdminDiagnostics.vue';
import GenerationChargeStatus from '@/components/GenerationChargeStatus.vue';
import GenerationImagePanel from '@/components/GenerationImagePanel.vue';
import GenerationStatusAlert from '@/components/GenerationStatusAlert.vue';
import GenerationStatusBadges from '@/components/GenerationStatusBadges.vue';

const props = defineProps<{
    generation: Generation | null;
}>();

const isOpen = defineModel<boolean>('open', { required: true });

const page = usePage();

const diagnostics = ref<GenerationDiagnostics | null>(null);

const isAdmin = computed(() => page.props.auth.user.role === 'admin');

const diagnosticsRequest = useHttp<
    Record<string, never>,
    { generation: Generation }
>({});

const loadDiagnostics = async (): Promise<void> => {
    if (!isAdmin.value || !props.generation) {
        return;
    }

    try {
        const response = await diagnosticsRequest.get(
            diagnosticsRoute.url(props.generation.uuid),
        );
        diagnostics.value = response?.generation.diagnostics ?? null;
    } catch {
        diagnostics.value = null;
    }
};

watch(
    () => [isOpen.value, props.generation?.uuid] as const,
    ([isModalOpen, uuid]) => {
        if (!isModalOpen || !uuid) {
            diagnostics.value = null;

            return;
        }

        void loadDiagnostics();
    },
    { immediate: true },
);

const emit = defineEmits<{
    retry: [generation: Generation];
}>();
</script>

<template>
    <UModal
        v-model:open="isOpen"
        :title="$t('Generation details')"
        :ui="{ content: 'sm:max-w-5xl' }"
    >
        <template #body>
            <div v-if="generation" class="pr-1">
                <div
                    class="grid gap-8 lg:grid-cols-[minmax(0,1.2fr)_minmax(18rem,0.8fr)]"
                >
                    <div class="min-w-0 space-y-6">
                        <div
                            v-if="
                                generation.image_url ||
                                ['queued', 'processing'].includes(
                                    generation.status,
                                )
                            "
                            class="space-y-2"
                        >
                            <GenerationImagePanel :generation="generation" />
                            <p
                                v-if="generation.image_url"
                                class="text-xs text-muted"
                            >
                                {{
                                    $t('Signed image expires :date', {
                                        date: formatDate(
                                            generation.image_url_expires_at,
                                        ),
                                    })
                                }}
                            </p>
                        </div>

                        <section
                            aria-labelledby="modal-prompt-heading"
                            class="space-y-4"
                        >
                            <h2
                                id="modal-prompt-heading"
                                class="text-sm font-medium text-highlighted"
                            >
                                {{ $t('Prompt') }}
                            </h2>
                            <p
                                class="max-w-prose leading-7 whitespace-pre-wrap text-default"
                            >
                                {{ generation.prompt }}
                            </p>

                            <div
                                v-if="generation.reference_images.length"
                                class="space-y-2 border-t border-muted pt-4"
                            >
                                <h3
                                    class="text-sm font-medium text-highlighted"
                                >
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
                                            class="text-primary underline-offset-4 hover:underline"
                                            >{{ url }}</a
                                        >
                                    </li>
                                </ul>
                            </div>
                        </section>
                    </div>

                    <aside class="space-y-6">
                        <div
                            class="flex flex-wrap items-start justify-between gap-4"
                        >
                            <GenerationStatusBadges
                                :status="generation.status"
                                :stalled="generation.stalled"
                            />
                            <GenerationChargeStatus :generation="generation" />
                        </div>

                        <GenerationStatusAlert :generation="generation" />

                        <section
                            v-if="generation.reservation"
                            aria-labelledby="modal-reservation-heading"
                            class="border-t border-muted pt-4"
                        >
                            <h2
                                id="modal-reservation-heading"
                                class="text-sm font-medium text-highlighted"
                            >
                                {{ $t('Credit reservation') }}
                            </h2>
                            <dl class="mt-3 space-y-3 text-sm">
                                <div
                                    class="flex items-center justify-between gap-4"
                                >
                                    <dt class="text-muted">
                                        {{ $t('Maximum hold') }}
                                    </dt>
                                    <dd class="text-highlighted tabular-nums">
                                        ${{
                                            displayUserAmount(
                                                generation.reservation
                                                    .maximum_amount,
                                            )
                                        }}
                                    </dd>
                                </div>
                                <div
                                    class="flex items-center justify-between gap-4"
                                >
                                    <dt class="text-muted">
                                        {{ $t('State') }}
                                    </dt>
                                    <dd class="text-highlighted">
                                        {{
                                            generation.reservation.state ===
                                            'active'
                                                ? $t('Active')
                                                : generation.reservation
                                                        .state === 'settled'
                                                  ? $t('Settled')
                                                  : $t('Released')
                                        }}
                                    </dd>
                                </div>
                            </dl>
                        </section>

                        <section
                            aria-labelledby="modal-quote-heading"
                            class="border-t border-muted pt-4"
                        >
                            <h2
                                id="modal-quote-heading"
                                class="text-sm font-medium text-highlighted"
                            >
                                {{ $t('Original price estimate') }}
                            </h2>
                            <p class="mt-3 text-sm text-muted">
                                {{
                                    $t(
                                        'Before generating, we expected your final charge to be between',
                                    )
                                }}
                                ${{
                                    displayUserAmount(
                                        generation.quote.estimates.minimum
                                            .user_charge,
                                    )
                                }}
                                {{ $t('and') }}
                                ${{
                                    displayUserAmount(
                                        generation.quote.estimates.maximum
                                            .user_charge,
                                    )
                                }}.
                            </p>
                        </section>

                        <section
                            aria-labelledby="modal-request-heading"
                            class="border-t border-muted pt-4"
                        >
                            <h2
                                id="modal-request-heading"
                                class="text-sm font-medium text-highlighted"
                            >
                                {{ $t('Request details') }}
                            </h2>
                            <dl class="mt-3 space-y-3 text-sm">
                                <div
                                    class="flex items-center justify-between gap-4"
                                >
                                    <dt class="text-muted">{{ $t('Size') }}</dt>
                                    <dd class="text-highlighted">
                                        {{
                                            generation.size.replace('x', ' × ')
                                        }}
                                    </dd>
                                </div>
                                <div
                                    class="flex items-center justify-between gap-4"
                                >
                                    <dt class="text-muted">
                                        {{ $t('Quality') }}
                                    </dt>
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
                                <div
                                    class="flex items-center justify-between gap-4"
                                >
                                    <dt class="text-muted">
                                        {{ $t('Submitted') }}
                                    </dt>
                                    <dd class="text-highlighted">
                                        {{ formatDate(generation.created_at) }}
                                    </dd>
                                </div>
                            </dl>
                        </section>
                    </aside>
                </div>

                <GenerationAdminDiagnostics
                    v-if="diagnostics"
                    :diagnostics="diagnostics"
                    class="mt-8"
                />
            </div>
        </template>

        <template #footer>
            <div
                v-if="generation"
                class="flex w-full flex-col-reverse gap-2 sm:flex-row sm:justify-end"
            >
                <UButton
                    color="neutral"
                    variant="ghost"
                    :label="$t('Close')"
                    @click="isOpen = false"
                />
                <UButton
                    v-if="generation.can_retry"
                    icon="i-lucide-refresh-cw"
                    :label="$t('Retry generation')"
                    @click="emit('retry', generation)"
                />
            </div>
        </template>
    </UModal>
</template>
