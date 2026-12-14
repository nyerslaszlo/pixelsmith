<script setup lang="ts">
import { computed } from 'vue';
import { Link, usePage } from '@inertiajs/vue3';
import { dashboard } from '@/routes';
import AdminTopbarNav from '@/components/AdminTopbarNav.vue';
import AppLogo from '@/components/AppLogo.vue';
import UserMenuContent from '@/components/UserMenuContent.vue';

const page = usePage();
const auth = computed(() => page.props.auth);
</script>

<template>
    <UDashboardNavbar>
        <template #left>
            <UDashboardSidebarCollapse class="hidden lg:inline-flex" />

            <Link
                :href="dashboard()"
                class="flex items-center gap-2 rounded-md focus-visible:outline-2 focus-visible:outline-offset-4 focus-visible:outline-primary"
            >
                <AppLogo />
                <span
                    class="hidden text-sm font-medium text-highlighted sm:inline"
                >
                    {{ $t('Studio') }}
                </span>
            </Link>
        </template>

        <template #right>
            <AdminTopbarNav />

            <UserMenuContent :user="auth.user">
                <UButton
                    color="neutral"
                    variant="ghost"
                    :aria-label="$t('Open the user menu')"
                    class="rounded-full p-1"
                >
                    <UAvatar
                        :src="auth.user.avatar || undefined"
                        :alt="auth.user.name"
                        size="sm"
                    />
                </UButton>
            </UserMenuContent>
        </template>
    </UDashboardNavbar>
</template>
