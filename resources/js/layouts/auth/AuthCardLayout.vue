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
        class="flex min-h-dvh items-center justify-center bg-muted px-4 py-10 sm:px-6"
    >
        <div class="w-full max-w-md space-y-6">
            <Link
                :href="home()"
                class="mx-auto flex size-10 items-center justify-center rounded-md focus-visible:outline-2 focus-visible:outline-offset-4 focus-visible:outline-primary"
            >
                <AppLogoIcon class="size-9 fill-current text-highlighted" />
                <span class="sr-only">{{ $t('Go to the home page') }}</span>
            </Link>
            <UCard>
                <template #header>
                    <div class="space-y-2 text-center">
                        <h1 class="text-xl font-semibold text-highlighted">
                            {{ title }}
                        </h1>
                        <p v-if="description" class="text-sm text-muted">
                            {{ description }}
                        </p>
                    </div>
                </template>
                <slot />
            </UCard>
        </div>
    </main>
</template>
