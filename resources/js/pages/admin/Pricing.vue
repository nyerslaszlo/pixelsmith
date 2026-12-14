<script setup lang="ts">
import { computed } from 'vue';
import { Form, Head } from '@inertiajs/vue3';
import { trans } from 'laravel-vue-i18n';
import PricingController from '@/actions/App/Http/Controllers/Admin/PricingController';

const props = defineProps<{
    markupPercentage: string;
    updatedAt: string | null;
    updatedBy: string | null;
}>();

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
    <div class="mx-auto w-full max-w-[96rem] p-4 sm:p-6 lg:p-8">
        <Head :title="$t('Pricing settings')" />

        <header
            class="flex flex-col items-start justify-between gap-2 border-b border-muted pb-5 sm:flex-row sm:items-end"
        >
            <div>
                <h1
                    class="text-2xl font-semibold tracking-tight text-highlighted"
                >
                    {{ $t('Pricing settings') }}
                </h1>
                <p class="mt-1 text-sm text-muted">
                    {{
                        $t(
                            'Set the markup applied to future generation quotes.',
                        )
                    }}
                </p>
            </div>
        </header>

        <section
            aria-labelledby="plain-markup-heading"
            class="mt-8 grid gap-8 border-y border-muted py-6 max-md:gap-4 max-md:py-4.5 lg:grid-cols-[minmax(14rem,38%)_minmax(0,1fr)]"
        >
            <div>
                <h2
                    id="plain-markup-heading"
                    class="text-base font-semibold tracking-[-0.01em] text-highlighted"
                >
                    {{ $t('Global markup') }}
                </h2>
                <p
                    class="mt-1.5 max-w-[34ch] text-[0.8125rem] leading-[1.45] text-muted"
                >
                    {{
                        $t(
                            'This percentage is added to the base image cost. Existing quotes and charges never change.',
                        )
                    }}
                </p>
            </div>
            <div>
                <Form
                    :key="markupPercentage"
                    v-bind="PricingController.update.form()"
                    set-defaults-on-success
                    #default="{ errors, processing, recentlySuccessful }"
                    class="grid items-end gap-3 max-md:grid-cols-1 lg:grid-cols-[minmax(0,1fr)_auto]"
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
                            :aria-label="$t('Markup percentage')"
                            class="w-full"
                        >
                            <template #trailing
                                ><span class="text-sm text-muted"
                                    >%</span
                                ></template
                            >
                        </UInput>
                    </UFormField>
                    <div class="flex flex-wrap items-center gap-3">
                        <UButton
                            type="submit"
                            :loading="processing"
                            :label="$t('Save markup')"
                        />
                        <p
                            v-if="recentlySuccessful"
                            role="status"
                            class="text-sm text-success"
                        >
                            {{ $t('Global markup updated.') }}
                        </p>
                    </div>
                </Form>
                <p class="mt-4 text-xs leading-[1.4] text-muted">
                    {{ updatedDescription }}
                </p>
            </div>
        </section>
    </div>
</template>
