import { useConnectionStatus } from '@laravel/echo-vue';
import { usePoll } from '@inertiajs/vue3';
import {
    computed,
    onBeforeUnmount,
    toValue,
    watch,
    type MaybeRefOrGetter,
} from 'vue';

type GenerationPollingOptions = {
    props: string[];
    active: MaybeRefOrGetter<boolean>;
};

/**
 * Live props handle updates while Reverb is connected. Poll only while a
 * generation is active and the websocket is unavailable, so a dropped
 * connection does not leave the gallery stuck until the next reload.
 */
export function useGenerationPolling(options: GenerationPollingOptions) {
    const connectionStatus = useConnectionStatus();
    const active = computed(() => toValue(options.active));
    const websocketsUnavailable = computed(() =>
        ['disconnected', 'reconnecting', 'failed'].includes(
            connectionStatus.value,
        ),
    );

    const { start, stop } = usePoll(
        5000,
        () => ({
            only: options.props,
            showProgress: false,
        }),
        {
            autoStart: false,
            background: 'throttle',
        },
    );

    watch(
        [active, websocketsUnavailable],
        ([hasActiveGenerations, unavailable]) => {
            if (hasActiveGenerations && unavailable) {
                start();
            } else {
                stop();
            }
        },
        { immediate: true },
    );

    onBeforeUnmount(stop);
}
