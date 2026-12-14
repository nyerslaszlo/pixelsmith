<script setup lang="ts">
import type { User } from '@/types';

withDefaults(
    defineProps<{
        user: User;
        showEmail?: boolean;
    }>(),
    {
        showEmail: false,
    },
);
</script>

<template>
    <div class="contents">
        <UAvatar
            :src="user.avatar || undefined"
            :alt="user.name"
            size="sm"
            class="shrink-0"
        />
        <div class="grid min-w-0 flex-1 text-left text-sm leading-tight">
            <span class="truncate font-medium text-default">
                {{ user.name }}
            </span>
            <span v-if="showEmail" class="truncate text-xs text-muted">
                {{ user.email }}
            </span>
        </div>
    </div>
</template>
