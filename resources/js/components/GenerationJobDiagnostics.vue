<script setup lang="ts">
import { formatDate } from '@/lib/format';
import type { GenerationJobDiagnostics } from '@/types';

defineProps<{
    jobs: GenerationJobDiagnostics[];
}>();
</script>

<template>
    <ol class="space-y-4">
        <li
            v-for="(job, jobIndex) in jobs"
            :key="`${job.type}-${jobIndex}`"
            class="space-y-4 rounded-lg border border-muted p-4"
        >
            <div class="flex flex-wrap items-center gap-2">
                <UBadge
                    color="neutral"
                    variant="subtle"
                    :label="
                        $t(
                            job.type === 'submission'
                                ? 'Submission'
                                : 'Reconciliation',
                        )
                    "
                />
                <UBadge
                    :color="
                        job.status === 'failed'
                            ? 'error'
                            : job.status === 'completed'
                              ? 'success'
                              : 'info'
                    "
                    variant="subtle"
                    :label="
                        $t(
                            job.status.charAt(0).toUpperCase() +
                                job.status.slice(1),
                        )
                    "
                />
                <span class="text-sm text-muted">
                    {{
                        $t('Provider attempts: :count', {
                            count: String(job.attempts),
                        })
                    }}
                </span>
            </div>

            <p v-if="job.progress" class="text-sm text-muted">
                {{ job.progress }}
            </p>

            <div
                v-if="job.failure_code || job.failure_message"
                class="space-y-1"
            >
                <p
                    v-if="job.failure_code"
                    class="font-mono text-sm break-all text-highlighted"
                >
                    {{ job.failure_code }}
                </p>
                <p v-if="job.failure_message" class="text-sm text-muted">
                    {{ job.failure_message }}
                </p>
            </div>

            <dl class="grid gap-4 text-sm sm:grid-cols-2 xl:grid-cols-3">
                <div>
                    <dt class="font-medium text-highlighted">
                        {{ $t('Queue UUID') }}
                    </dt>
                    <dd class="mt-1 font-mono break-all text-muted">
                        {{ job.queue_uuid ?? '—' }}
                    </dd>
                </div>
                <div>
                    <dt class="font-medium text-highlighted">
                        {{ $t('Queued') }}
                    </dt>
                    <dd class="mt-1 text-muted">
                        {{ formatDate(job.queued_at) }}
                    </dd>
                </div>
                <div>
                    <dt class="font-medium text-highlighted">
                        {{ $t('Next available') }}
                    </dt>
                    <dd class="mt-1 text-muted">
                        {{ formatDate(job.available_at) }}
                    </dd>
                </div>
                <div>
                    <dt class="font-medium text-highlighted">
                        {{ $t('Started') }}
                    </dt>
                    <dd class="mt-1 text-muted">
                        {{ formatDate(job.started_at) }}
                    </dd>
                </div>
                <div>
                    <dt class="font-medium text-highlighted">
                        {{ $t('Last provider attempt') }}
                    </dt>
                    <dd class="mt-1 text-muted">
                        {{ formatDate(job.last_attempt_at) }}
                    </dd>
                </div>
                <div>
                    <dt class="font-medium text-highlighted">
                        {{ $t('Finished') }}
                    </dt>
                    <dd class="mt-1 text-muted">
                        {{ formatDate(job.finished_at) }}
                    </dd>
                </div>
                <div>
                    <dt class="font-medium text-highlighted">
                        {{ $t('Failed at') }}
                    </dt>
                    <dd class="mt-1 text-muted">
                        {{ formatDate(job.failed_at) }}
                    </dd>
                </div>
            </dl>
        </li>
    </ol>
</template>
