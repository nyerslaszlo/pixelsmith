<script setup lang="ts">
import { computed } from 'vue';
import { router, usePage } from '@inertiajs/vue3';
import type { NavigationMenuItem } from '@nuxt/ui';
import { adminNavigation } from '@/lib/navigation';
import { dashboard } from '@/routes';

const page = usePage();
const isAdmin = computed(() => page.props.auth.user.role === 'admin');
const isStudioPage = computed(() => page.url === dashboard().url);
const navigation = computed(() =>
    adminNavigation().filter(
        (item) => !(isStudioPage.value && item.key === 'studio'),
    ),
);
const navigationItems = computed<NavigationMenuItem[]>(() =>
    isAdmin.value
        ? navigation.value.map((item) => ({
              label: item.label,
              to: item.to,
              icon: item.icon,
          }))
        : [],
);
const dropdownItems = computed(() =>
    navigation.value.map((item) => ({
        label: item.label,
        icon: item.icon,
        onSelect: () => router.visit(item.to),
    })),
);
</script>

<template>
    <div v-if="isAdmin" class="contents">
        <UNavigationMenu
            :items="navigationItems"
            highlight
            class="hidden lg:flex"
        />
        <UDropdownMenu :items="dropdownItems" class="lg:hidden">
            <UButton
                icon="i-lucide-shield-check"
                color="neutral"
                variant="ghost"
                :aria-label="$t('Admin menu')"
            />
        </UDropdownMenu>
    </div>
</template>
