<script setup lang="ts">
import { Link, usePage } from '@inertiajs/vue3';
import AppLogoIcon from '@/components/AppLogoIcon.vue';
import { home } from '@/routes';

const page = usePage();
const name = page.props.name;

defineProps<{
    title?: string;
    description?: string;
}>();
</script>

<template>
    <main class="grid min-h-dvh lg:grid-cols-2">
        <div class="hidden bg-inverted p-10 text-inverted lg:flex">
            <Link
                :href="home()"
                class="flex h-fit items-center gap-2 rounded-md text-lg font-medium focus-visible:outline-2 focus-visible:outline-offset-4 focus-visible:outline-inverted"
            >
                <AppLogoIcon class="size-8 fill-current" />
                {{ name }}
            </Link>
        </div>
        <div class="flex items-center justify-center px-4 py-10 sm:px-8">
            <UPageCard class="w-full max-w-md" :ui="{ body: 'p-6 sm:p-8' }">
                <div class="mb-6 space-y-2 text-center">
                    <h1 class="text-2xl font-semibold text-highlighted">
                        {{ title }}
                    </h1>
                    <p v-if="description" class="text-sm text-muted">
                        {{ description }}
                    </p>
                </div>
                <slot />
            </UPageCard>
        </div>
    </main>
</template>
