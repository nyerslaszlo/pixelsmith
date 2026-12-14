<script setup lang="ts">
import { Head, Link, usePage } from '@inertiajs/vue3';
import { trans } from 'laravel-vue-i18n';
import CreditBalancePanel from '@/components/CreditBalancePanel.vue';
import GenerationStatusBadges from '@/components/GenerationStatusBadges.vue';
import { displayDecimal, formatDate } from '@/lib/format';
import { useGenerationLiveProps } from '@/composables/useGenerationLiveProps';
import { dashboard } from '@/routes';
import { create, index, show } from '@/routes/generations';
import type { CreditBalance, CreditPack, Generation } from '@/types';

const props = defineProps<{
    recentGenerations: Generation[];
    creditBalance: CreditBalance;
    creditPack: CreditPack;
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
</script>

<template>
    <Head :title="$t('Dashboard')" />

    <div class="history-list-page dashboard-home">
        <header class="history-header">
            <div>
                <h1>{{ $t('Dashboard') }}</h1>
                <p>
                    {{
                        $t(
                            'Start a new image or check your latest generation results.',
                        )
                    }}
                </p>
            </div>
            <div class="dashboard-actions">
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
                    :label="$t('View history')"
                />
            </div>
        </header>

        <CreditBalancePanel
            :balance="creditBalance"
            :pack="creditPack"
            class="mt-6"
        />

        <section class="recent-section" aria-labelledby="recent-heading">
            <div class="recent-heading">
                <h2 id="recent-heading">{{ $t('Recent generations') }}</h2>
                <UButton
                    :to="index.url()"
                    color="neutral"
                    variant="ghost"
                    trailing-icon="i-lucide-arrow-right"
                    :label="$t('View all')"
                />
            </div>

            <div v-if="recentGenerations.length === 0" class="recent-empty">
                <UIcon name="i-lucide-images" class="size-9 text-dimmed" />
                <p class="text-sm text-muted">
                    {{ $t('Your submitted image requests will appear here.') }}
                </p>
                <UButton
                    :to="create.url()"
                    :label="$t('Start your first generation')"
                />
            </div>

            <div v-else class="history-list">
                <article
                    v-for="generation in recentGenerations"
                    :key="generation.uuid"
                    class="history-row"
                >
                    <Link
                        v-if="generation.image_url"
                        :href="show.url(generation.uuid)"
                        :aria-label="$t('View generation')"
                        class="rounded-lg focus-visible:outline-2 focus-visible:outline-offset-2 focus-visible:outline-primary"
                    >
                        <img
                            :src="generation.image_url"
                            alt=""
                            loading="lazy"
                            class="history-thumb"
                        />
                    </Link>
                    <div v-else class="history-thumb-placeholder">
                        <UIcon name="i-lucide-image" class="size-6" />
                    </div>

                    <div class="history-main">
                        <div class="history-status">
                            <GenerationStatusBadges
                                :status="generation.status"
                                :stalled="generation.stalled"
                            />
                            <span class="history-date">{{
                                $t('Submitted :date', {
                                    date: formatDate(generation.created_at),
                                })
                            }}</span>
                        </div>
                        <Link
                            :href="show.url(generation.uuid)"
                            class="history-prompt"
                            >{{ generation.prompt }}</Link
                        >
                        <p class="history-meta">
                            {{ generation.size.replace('x', ' × ') }} ·
                            {{
                                $t(
                                    generation.quality.charAt(0).toUpperCase() +
                                        generation.quality.slice(1),
                                )
                            }}
                        </p>
                    </div>

                    <div class="history-charge">
                        <div>
                            <p class="history-charge-label">
                                {{
                                    generation.actual_user_charge !== null
                                        ? $t('Actual charge')
                                        : generation.reservation?.state ===
                                            'active'
                                          ? $t('Reserved maximum')
                                          : $t('Nominal estimate')
                                }}
                            </p>
                            <p class="history-amount">
                                ${{
                                    displayDecimal(
                                        generation.actual_user_charge ??
                                            (generation.reservation?.state ===
                                            'active'
                                                ? generation.reservation
                                                      .maximum_amount
                                                : generation.quote.estimates
                                                      .nominal.user_charge),
                                    )
                                }}
                            </p>
                            <p class="history-note">
                                {{
                                    generation.actual_user_charge !== null
                                        ? $t('Based on actual token usage.')
                                        : generation.reservation?.state ===
                                            'active'
                                          ? $t(
                                                'Held until the final result; unused credits are released.',
                                            )
                                          : $t(
                                                'Before actual token usage is known.',
                                            )
                                }}
                            </p>
                        </div>
                        <UButton
                            :to="show.url(generation.uuid)"
                            color="neutral"
                            variant="ghost"
                            trailing-icon="i-lucide-arrow-right"
                            :label="$t('View generation')"
                            class="history-charge-action"
                        />
                    </div>
                </article>
            </div>
        </section>
    </div>
</template>
