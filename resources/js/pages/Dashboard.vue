<script setup lang="ts">
import { Head } from '@inertiajs/vue3';
import { trans } from 'laravel-vue-i18n';
import PlaceholderPattern from '@/components/PlaceholderPattern.vue';
import { dashboard } from '@/routes';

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

    <div class="flex flex-1 flex-col gap-6 p-4 sm:p-6">
        <UPageHeader
            :title="$t('Dashboard')"
            :description="$t('Your application overview.')"
        />

        <div class="grid auto-rows-min gap-4 md:grid-cols-3">
            <UCard
                v-for="index in 3"
                :key="index"
                :ui="{ body: 'relative aspect-video overflow-hidden p-0' }"
            >
                <PlaceholderPattern />
            </UCard>
        </div>

        <UCard :ui="{ body: 'relative min-h-96 overflow-hidden p-0' }">
            <PlaceholderPattern />
        </UCard>
    </div>
</template>
