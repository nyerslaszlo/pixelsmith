<script setup lang="ts">
import { Form } from '@inertiajs/vue3';
import { ref, useTemplateRef } from 'vue';
import ProfileController from '@/actions/App/Http/Controllers/Settings/ProfileController';
import Heading from '@/components/Heading.vue';
import PasswordInput from '@/components/PasswordInput.vue';

const passwordInput = useTemplateRef('passwordInput');
const isOpen = ref(false);
</script>

<template>
    <div class="space-y-6">
        <Heading
            variant="small"
            title="Delete account"
            description="Delete your account and all of its resources."
        />
        <UAlert
            color="error"
            variant="soft"
            icon="i-lucide-triangle-alert"
            :title="$t('Warning')"
            :description="
                $t('Please proceed with caution, this cannot be undone.')
            "
        >
            <template #actions>
                <UModal
                    v-model:open="isOpen"
                    :title="$t('Are you sure you want to delete your account?')"
                    :description="
                        $t(
                            'Once your account is deleted, all of its resources and data will also be permanently deleted. Please enter your password to confirm you would like to permanently delete your account.',
                        )
                    "
                >
                    <UButton
                        color="error"
                        variant="soft"
                        :label="$t('Delete account')"
                        data-test="delete-user-button"
                    />

                    <template #body>
                        <Form
                            v-bind="ProfileController.destroy.form()"
                            reset-on-success
                            @error="passwordInput?.focus()"
                            :options="{ preserveScroll: true }"
                            class="space-y-6"
                            #default="{
                                errors,
                                processing,
                                reset,
                                clearErrors,
                            }"
                        >
                            <UFormField
                                name="password"
                                :label="$t('Password')"
                                :error="errors.password"
                            >
                                <PasswordInput
                                    id="password"
                                    ref="passwordInput"
                                    name="password"
                                    autocomplete="current-password"
                                    :placeholder="$t('Password')"
                                    autofocus
                                />
                            </UFormField>

                            <div
                                class="flex flex-col-reverse gap-2 sm:flex-row sm:justify-end"
                            >
                                <UButton
                                    type="button"
                                    color="neutral"
                                    variant="outline"
                                    :label="$t('Cancel')"
                                    @click="
                                        clearErrors();
                                        reset();
                                        isOpen = false;
                                    "
                                />
                                <UButton
                                    type="submit"
                                    color="error"
                                    :loading="processing"
                                    :disabled="processing"
                                    :label="$t('Delete account')"
                                    data-test="confirm-delete-user-button"
                                />
                            </div>
                        </Form>
                    </template>
                </UModal>
            </template>
        </UAlert>
    </div>
</template>
