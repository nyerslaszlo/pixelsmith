import { useConnectionStatus, useEcho } from '@laravel/echo-vue';
import { router, usePoll } from '@inertiajs/vue3';
import {
    computed,
    onBeforeUnmount,
    toValue,
    watch,
    type MaybeRefOrGetter,
} from 'vue';

type GenerationUpdatedPayload = {
    uuid: string;
};

type GenerationLivePropsOptions = {
    channel: string;
    props: string[];
    active: MaybeRefOrGetter<boolean>;
    generationUuid?: MaybeRefOrGetter<string>;
    interval?: number;
};

export function useGenerationLiveProps(options: GenerationLivePropsOptions) {
    const connectionStatus = useConnectionStatus();
    const active = computed(() => toValue(options.active));
    const websocketsUnavailable = computed(() =>
        ['disconnected', 'reconnecting', 'failed'].includes(
            connectionStatus.value,
        ),
    );

    const refresh = () => {
        router.reload({
            only: options.props,
            showProgress: false,
        });
    };

    useEcho<GenerationUpdatedPayload>(
        options.channel,
        '\\App\\Events\\GenerationUpdated',
        (event) => {
            if (
                options.generationUuid !== undefined &&
                event.uuid !== toValue(options.generationUuid)
            ) {
                return;
            }

            refresh();
        },
    );

    const { polling, start, stop } = usePoll(
        options.interval ?? 5000,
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

    return { connectionStatus, polling };
}
