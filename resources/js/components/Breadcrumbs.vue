<script setup lang="ts">
import { computed } from 'vue';
import type { BreadcrumbItem as NuxtBreadcrumbItem } from '@nuxt/ui';
import { toUrl } from '@/lib/utils';
import type { BreadcrumbItem } from '@/types';

const props = defineProps<{
    breadcrumbs: BreadcrumbItem[];
}>();

const items = computed<NuxtBreadcrumbItem[]>(() =>
    props.breadcrumbs.map((item) => ({
        label: item.title,
        to: toUrl(item.href),
    })),
);
</script>

<template>
    <UBreadcrumb :items="items" />
</template>
