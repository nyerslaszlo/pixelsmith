<script setup lang="ts">
import { Head } from '@inertiajs/vue3';
import { trans } from 'laravel-vue-i18n';
import { edit } from '@/routes/appearance';
import AppearanceTabs from '@/components/AppearanceTabs.vue';
import Heading from '@/components/Heading.vue';

defineOptions({
    layout: {
        breadcrumbs: [
            {
                title: trans('Appearance settings'),
                href: edit(),
            },
        ],
    },
});
</script>

<template>
    <div class="space-y-12">
        <Head :title="$t('Appearance settings')" />

        <h1 class="sr-only">{{ $t('Appearance settings') }}</h1>

        <div class="space-y-6">
            <Heading
                variant="small"
                :title="$t('Appearance settings')"
                :description="
                    $t('Update the appearance settings for your account.')
                "
            />
            <AppearanceTabs />
        </div>
    </div>
</template>
