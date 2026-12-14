<script setup lang="ts">
import { computed } from 'vue';
import { Form, Head, Link, usePage } from '@inertiajs/vue3';
import { trans } from 'laravel-vue-i18n';
import ProfileController from '@/actions/App/Http/Controllers/Settings/ProfileController';
import { edit } from '@/routes/profile';
import { send } from '@/routes/verification';
import DeleteUser from '@/components/DeleteUser.vue';
import Heading from '@/components/Heading.vue';

defineOptions({
    layout: {
        breadcrumbs: [
            {
                title: trans('Profile settings'),
                href: edit(),
            },
        ],
    },
});

const page = usePage();
const user = computed(() => page.props.auth.user);
</script>

<template>
    <div class="space-y-12">
        <Head :title="$t('Profile settings')" />

        <h1 class="sr-only">{{ $t('Profile settings') }}</h1>

        <div class="flex flex-col space-y-6">
            <Heading
                variant="small"
                :title="$t('Profile')"
                :description="$t('Update your name and email address.')"
            />

            <Form
                v-bind="ProfileController.update.form()"
                #default="{ errors, processing }"
                class="space-y-6"
            >
                <UFormField
                    name="name"
                    :label="$t('Name')"
                    :error="errors.name"
                >
                    <UInput
                        id="name"
                        name="name"
                        :default-value="user.name"
                        required
                        autocomplete="name"
                        :placeholder="$t('Full name')"
                        class="w-full"
                    />
                </UFormField>

                <UFormField
                    name="email"
                    :label="$t('Email address')"
                    :error="errors.email"
                >
                    <UInput
                        id="email"
                        type="email"
                        name="email"
                        :default-value="user.email"
                        required
                        autocomplete="username"
                        :placeholder="$t('Email address')"
                        class="w-full"
                    />
                </UFormField>

                <template
                    v-if="page.props.mustVerifyEmail && !user.email_verified_at"
                >
                    <UAlert
                        color="warning"
                        variant="soft"
                        icon="i-lucide-mail-warning"
                    >
                        <template #description>
                            {{ $t('Your email address is unverified.') }}
                            <Link
                                :href="send()"
                                as="button"
                                class="font-medium text-default underline underline-offset-4"
                            >
                                {{
                                    $t(
                                        'Click here to re-send the verification email.',
                                    )
                                }}
                            </Link>
                        </template>
                    </UAlert>

                    <UAlert
                        v-if="page.props.status === 'verification-link-sent'"
                        color="success"
                        variant="soft"
                        :title="
                            $t(
                                'A new verification link has been sent to your email address.',
                            )
                        "
                    />
                </template>

                <UButton
                    type="submit"
                    :loading="processing"
                    :disabled="processing"
                    :label="$t('Save')"
                    data-test="update-profile-button"
                />
            </Form>
        </div>

        <DeleteUser />
    </div>
</template>
