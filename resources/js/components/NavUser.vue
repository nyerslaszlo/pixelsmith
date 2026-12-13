<script setup lang="ts">
import { usePage } from '@inertiajs/vue3';
import { computed } from 'vue';
import UserInfo from '@/components/UserInfo.vue';
import UserMenuContent from '@/components/UserMenuContent.vue';

withDefaults(
    defineProps<{
        collapsed?: boolean;
    }>(),
    {
        collapsed: false,
    },
);

const page = usePage();
const user = computed(() => page.props.auth.user);
</script>

<template>
    <UserMenuContent
        :user="user"
        :content="{ side: 'right', align: 'end', sideOffset: 8 }"
    >
        <UButton
            color="neutral"
            variant="ghost"
            block
            :class="collapsed ? 'justify-center px-0' : 'justify-start'"
            :aria-label="$t('Open the user menu')"
            data-test="sidebar-menu-button"
        >
            <UserInfo v-if="!collapsed" :user="user" />
            <UAvatar
                v-else
                :src="user.avatar || undefined"
                :alt="user.name"
                size="sm"
            />
            <UIcon
                v-if="!collapsed"
                name="i-lucide-chevrons-up-down"
                class="ml-auto size-4 shrink-0 text-dimmed"
            />
        </UButton>
    </UserMenuContent>
</template>
