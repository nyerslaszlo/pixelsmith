<script setup lang="ts">
import { Head } from '@inertiajs/vue3';
import { dashboard, login } from '@/routes';
</script>

<template>
    <main class="grid min-h-screen place-items-center bg-default px-6">
        <Head title="Pixelsmith" />

        <div class="text-center">
            <h1
                class="text-5xl font-semibold tracking-tight text-highlighted sm:text-6xl"
            >
                Pixelsmith
            </h1>
            <UButton
                :to="$page.props.auth.user ? dashboard() : login()"
                :label="$page.props.auth.user ? $t('Dashboard') : $t('Log in')"
                size="lg"
                class="mt-8"
            />
        </div>
    </main>
</template>
