<script setup lang="ts">
import { Link } from '@inertiajs/vue3';
import AppLogoIcon from '@/components/AppLogoIcon.vue';
import { home } from '@/routes';

defineProps<{
    title?: string;
    description?: string;
}>();
</script>

<template>
    <main
        class="flex min-h-dvh items-center justify-center bg-default px-4 py-10 sm:px-6"
    >
        <div class="w-full max-w-md space-y-6">
            <div class="flex flex-col items-center gap-4 text-center">
                <Link
                    :href="home()"
                    class="rounded-md focus-visible:outline-2 focus-visible:outline-offset-4 focus-visible:outline-primary"
                >
                    <AppLogoIcon
                        class="size-10 fill-current text-highlighted"
                    />
                    <span class="sr-only">{{ $t('Go to the home page') }}</span>
                </Link>
                <div class="space-y-2">
                    <h1 class="text-2xl font-semibold text-highlighted">
                        {{ title }}
                    </h1>
                    <p v-if="description" class="text-sm text-muted">
                        {{ description }}
                    </p>
                </div>
            </div>
            <UPageCard :ui="{ body: 'p-6 sm:p-8' }">
                <slot />
            </UPageCard>
        </div>
    </main>
</template>
