<script setup lang="ts">
import { Form, Head } from '@inertiajs/vue3';
import { trans } from 'laravel-vue-i18n';
import { computed } from 'vue';
import PricingController from '@/actions/App/Http/Controllers/Admin/PricingController';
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

    <div class="history-list-page">
        <header class="history-header">
            <div>
                <h1>{{ $t('Pricing settings') }}</h1>
                <p>
                    {{
                        $t(
                            'Set the markup applied to future generation quotes.',
                        )
                    }}
                </p>
            </div>
        </header>

        <section
            class="pricing-plain-section"
            aria-labelledby="plain-markup-heading"
        >
            <div>
                <h2 id="plain-markup-heading">{{ $t('Global markup') }}</h2>
                <p>
                    {{
                        $t(
                            'This percentage is added to the base image cost. Existing quotes and charges never change.',
                        )
                    }}
                </p>
            </div>
            <Form
                :key="markupPercentage"
                v-bind="PricingController.update.form()"
                set-defaults-on-success
                class="pricing-plain-form space-y-6"
                #default="{ errors, processing, recentlySuccessful }"
            >
                <UFormField
                    name="markup_percentage"
                    :label="$t('Markup percentage')"
                    :description="
                        $t(
                            'Enter a percentage from 0 through 1000, with up to two decimal places.',
                        )
                    "
                    :error="errors.markup_percentage"
                    required
                >
                    <UInput
                        name="markup_percentage"
                        :default-value="markupPercentage"
                        type="number"
                        inputmode="decimal"
                        min="0"
                        max="1000"
                        step="0.01"
                        autocomplete="off"
                        class="w-full"
                        :aria-label="$t('Markup percentage')"
                    >
                        <template #trailing
                            ><span class="text-sm text-muted">%</span></template
                        >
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
            <p class="pricing-plain-updated">{{ updatedDescription }}</p>
        </section>
    </div>
</template>
