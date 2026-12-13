<script setup lang="ts">
import { ref } from 'vue';
import type { Passkey } from '@/types/auth';

const props = defineProps<{
    passkey: Passkey;
}>();

const emit = defineEmits<{
    remove: [id: number, onError: () => void];
}>();

const isDeleting = ref(false);
const isOpen = ref(false);

const handleDelete = () => {
    isDeleting.value = true;
    emit('remove', props.passkey.id, () => {
        isDeleting.value = false;
    });
};
</script>

<template>
    <div class="flex items-center justify-between gap-4 p-4">
        <div class="flex min-w-0 items-center gap-3">
            <div
                class="flex size-10 shrink-0 items-center justify-center rounded-lg bg-muted"
            >
                <UIcon name="i-lucide-key-round" class="size-5 text-muted" />
            </div>
            <div class="min-w-0 space-y-1">
                <div class="flex flex-wrap items-center gap-2">
                    <p class="truncate font-medium text-default">
                        {{ passkey.name }}
                    </p>
                    <UBadge
                        v-if="passkey.authenticator"
                        color="neutral"
                        variant="subtle"
                        size="sm"
                        :label="passkey.authenticator"
                    />
                </div>
                <p class="text-sm text-muted">
                    {{ $t('Added :time', { time: passkey.created_at_diff }) }}
                    <template v-if="passkey.last_used_at_diff">
                        <span class="mx-1 text-dimmed">/</span>
                        {{
                            $t('Last used :time', {
                                time: passkey.last_used_at_diff,
                            })
                        }}
                    </template>
                </p>
            </div>
        </div>

        <UModal
            v-model:open="isOpen"
            :title="$t('Remove passkey')"
            :description="
                $t(
                    'Are you sure you want to remove the :name passkey? You will no longer be able to use it to sign in.',
                    { name: passkey.name },
                )
            "
        >
            <UButton
                color="error"
                variant="ghost"
                icon="i-lucide-trash-2"
                :aria-label="$t('Remove passkey')"
            />

            <template #footer>
                <UButton
                    color="neutral"
                    variant="outline"
                    :label="$t('Cancel')"
                    @click="isOpen = false"
                />
                <UButton
                    color="error"
                    :loading="isDeleting"
                    :disabled="isDeleting"
                    :label="$t(isDeleting ? 'Removing...' : 'Remove passkey')"
                    @click="handleDelete"
                />
            </template>
        </UModal>
    </div>
</template>
