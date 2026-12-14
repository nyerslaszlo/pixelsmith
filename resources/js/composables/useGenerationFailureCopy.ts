import { trans } from 'laravel-vue-i18n';
import { computed, toValue, type MaybeRefOrGetter } from 'vue';
import type { Generation } from '@/types';

export function useGenerationFailureCopy(
    generation: MaybeRefOrGetter<Generation>,
) {
    return computed(() => {
        const current = toValue(generation);
        const failure = current.failure;

        if (!failure) {
            return null;
        }

        if (failure.type === 'ambiguous') {
            return {
                title: trans("We're still confirming the result"),
                description:
                    current.job?.status === 'pending'
                        ? trans(
                              'Another attempt is scheduled using the original request, so no duplicate generation will be created.',
                          )
                        : trans(
                              'Automatic attempts could not confirm the outcome. Check back later and do not create a duplicate request.',
                          ),
            };
        }

        const copy = {
            service_unavailable: {
                title: 'Generation is temporarily unavailable',
                description:
                    'We could not submit this request. Try again later or contact support if the problem continues. No charge applies.',
            },
            content_policy: {
                title: 'The request was not accepted',
                description:
                    'Revise the prompt and reference images to meet our content guidelines, then obtain a fresh quote. No charge applies.',
            },
            invalid_request: {
                title: 'The request could not be submitted',
                description:
                    'Review the prompt, size, quality and reference images before starting a new request. No charge applies.',
            },
            submission_conflict: {
                title: 'This request could not be submitted safely',
                description:
                    'Start a new request from Generate rather than resubmitting this one. No charge applies.',
            },
            daily_limit: {
                title: 'The daily generation limit has been reached',
                description:
                    'Try a new request after midnight UTC. No charge applies and this request will not retry automatically.',
            },
            provider_unavailable: {
                title: 'We could not start this generation',
                description:
                    'Automatic attempts have finished. Try a new request later. No charge applies.',
            },
            generation_failed: {
                title: 'This generation did not produce an image',
                description:
                    'No charge applies. You can return to Generate to revise the request and obtain a fresh quote.',
            },
        } as const;

        return {
            title: trans(copy[failure.type].title),
            description: trans(copy[failure.type].description),
        };
    });
}
