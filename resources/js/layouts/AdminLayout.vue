<script setup lang="ts">
import AppContent from '@/components/AppContent.vue';
import AppShell from '@/components/AppShell.vue';
import AdminNavbar from '@/components/AdminNavbar.vue';
</script>

<template>
    <AppShell variant="sidebar">
        <AppContent variant="sidebar">
            <template #header>
                <AdminNavbar />
            </template>
            <slot />
        </AppContent>
    </AppShell>
</template>
