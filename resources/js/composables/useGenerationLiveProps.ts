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
        '\\App\\Events\\GenerationUpdatedEvent',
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
