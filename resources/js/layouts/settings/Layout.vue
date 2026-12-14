<script setup lang="ts">
import { computed } from 'vue';
import type { NavigationMenuItem } from '@nuxt/ui';
import { trans } from 'laravel-vue-i18n';
import { useCurrentUrl } from '@/composables/useCurrentUrl';
import { edit as editAppearance } from '@/routes/appearance';
import { edit as editProfile } from '@/routes/profile';
import { edit as editSecurity } from '@/routes/security';
import Heading from '@/components/Heading.vue';

const { isCurrentOrParentUrl } = useCurrentUrl();

const sidebarNavItems = computed<NavigationMenuItem[]>(() => [
    {
        label: trans('Profile'),
        to: editProfile().url,
        icon: 'i-lucide-user-round',
        active: isCurrentOrParentUrl(editProfile()),
    },
    {
        label: trans('Security'),
        to: editSecurity().url,
        icon: 'i-lucide-shield-check',
        active: isCurrentOrParentUrl(editSecurity()),
    },
    {
        label: trans('Appearance'),
        to: editAppearance().url,
        icon: 'i-lucide-palette',
        active: isCurrentOrParentUrl(editAppearance()),
    },
]);
</script>

<template>
    <div class="px-4 py-8 sm:px-6">
        <Heading
            :title="$t('Settings')"
            :description="$t('Manage your profile and account settings.')"
        />

        <div class="mt-8 flex flex-col gap-6 lg:flex-row lg:gap-12">
            <aside class="w-full shrink-0 lg:w-52">
                <UNavigationMenu
                    :items="sidebarNavItems"
                    orientation="vertical"
                    :aria-label="$t('Settings')"
                    class="w-full"
                />
            </aside>

            <USeparator class="lg:hidden" />

            <div class="min-w-0 flex-1 md:max-w-2xl">
                <section class="max-w-xl space-y-12">
                    <slot />
                </section>
            </div>
        </div>
    </div>
</template>
