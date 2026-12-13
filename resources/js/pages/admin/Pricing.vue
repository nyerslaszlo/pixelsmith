<script setup lang="ts">
import { Form, Head } from '@inertiajs/vue3';
import { trans } from 'laravel-vue-i18n';
import { computed } from 'vue';
import PricingController from '@/actions/App/Http/Controllers/Admin/PricingController';
import Heading from '@/components/Heading.vue';
import { edit } from '@/routes/admin/pricing';

const props = defineProps<{
    markupPercentage: string;
    updatedAt: string | null;
    updatedBy: string | null;
}>();

defineOptions({
    layout: {
        breadcrumbs: [
            {
                title: trans('Pricing settings'),
                href: edit(),
            },
        ],
    },
});

const updatedDescription = computed(() => {
    if (!props.updatedAt || !props.updatedBy) {
        return trans('No administrator has changed the initial markup.');
    }

    return trans('Last updated by :name on :date.', {
        name: props.updatedBy,
        date: new Date(props.updatedAt).toLocaleString('en', {
            dateStyle: 'medium',
            timeStyle: 'short',
        }),
    });
});
</script>

<template>
    <Head :title="$t('Pricing settings')" />

    <div class="flex flex-1 flex-col gap-6 p-4 sm:p-6">
        <UPageHeader
            :title="$t('Pricing settings')"
            :description="
                $t('Set the markup applied to future generation quotes.')
            "
        />

        <UCard class="max-w-2xl">
            <div class="space-y-6">
                <Heading
                    variant="small"
                    title="Global markup"
                    description="This percentage is added to Pixelforge's provider cost. Existing quotes and charges never change."
                />

                <Form
                    :key="markupPercentage"
                    v-bind="PricingController.update.form()"
                    set-defaults-on-success
                    class="space-y-6"
                    #default="{ errors, processing, recentlySuccessful }"
                >
                    <UFormField
                        name="markup_percentage"
                        :label="$t('Markup percentage')"
                        :description="
                            $t(
                                'Enter an exact decimal from 0% through 1000%, with up to nine decimal places.',
                            )
                        "
                        :error="errors.markup_percentage"
                        required
                    >
                        <UInput
                            name="markup_percentage"
                            :default-value="markupPercentage"
                            inputmode="decimal"
                            autocomplete="off"
                            class="w-full"
                            :aria-label="$t('Markup percentage')"
                        >
                            <template #trailing>
                                <span class="text-sm text-muted">%</span>
                            </template>
                        </UInput>
                    </UFormField>

                    <div class="flex flex-wrap items-center gap-4">
                        <UButton
                            type="submit"
                            :loading="processing"
                            :label="$t('Save markup')"
                        />
                        <p
                            v-if="recentlySuccessful"
                            class="text-sm text-success"
                            role="status"
                        >
                            {{ $t('Global markup updated.') }}
                        </p>
                    </div>
                </Form>

                <p class="text-sm text-muted">{{ updatedDescription }}</p>
            </div>
        </UCard>
    </div>
</template>
