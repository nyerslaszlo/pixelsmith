<script setup lang="ts">
import type { CreditBalance, CreditPack } from '@/types';
import AppContent from '@/components/AppContent.vue';
import AppShell from '@/components/AppShell.vue';
import StudioNavbar from '@/components/StudioNavbar.vue';
import StudioSidebar from '@/components/StudioSidebar.vue';

defineProps<{
    sizes: string[];
    qualities: string[];
    maximumReferenceImages: number;
    creditBalance: CreditBalance;
    creditPack: CreditPack;
}>();
</script>

<template>
    <AppShell variant="sidebar">
        <StudioSidebar
            :sizes="sizes"
            :qualities="qualities"
            :maximum-reference-images="maximumReferenceImages"
            :credit-balance="creditBalance"
            :credit-pack="creditPack"
        />
        <AppContent variant="sidebar">
            <template #header>
                <StudioNavbar />
            </template>
            <slot />
        </AppContent>
    </AppShell>
</template>
