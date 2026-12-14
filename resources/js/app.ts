import { createInertiaApp } from '@inertiajs/vue3';
import { echo } from '@inertiajs/vue3/echo';
import { configureEcho } from '@laravel/echo-vue';
import UApp from '@nuxt/ui/components/App.vue';
import ui from '@nuxt/ui/vue-plugin';
import { i18nVue } from 'laravel-vue-i18n';
import { createApp, createSSRApp, defineComponent, h } from 'vue';
import { initializeTheme } from '@/composables/useAppearance';
import AdminLayout from '@/layouts/AdminLayout.vue';
import AppLayout from '@/layouts/AppLayout.vue';
import AuthLayout from '@/layouts/AuthLayout.vue';
import SettingsLayout from '@/layouts/settings/Layout.vue';
import StudioLayout from '@/layouts/StudioLayout.vue';
import { initializeFlashToast } from '@/lib/flashToast';

configureEcho({
    broadcaster: 'reverb',
});

const appName = import.meta.env.VITE_APP_NAME || 'Laravel';
const languages = import.meta.glob('../../lang/*.json', {
    eager: true,
    import: 'default',
}) as Record<string, Record<string, string>>;

const FlashToastListener = defineComponent({
    name: 'FlashToastListener',
    setup() {
        initializeFlashToast();

        return () => null;
    },
});

void createInertiaApp({
    title: (title) => (title ? `${title} - ${appName}` : appName),
    live: echo(),
    layout: (name) => {
        switch (true) {
            case name === 'Welcome':
                return null;
            case name.startsWith('auth/'):
                return AuthLayout;
            case name.startsWith('settings/'):
                return [AppLayout, SettingsLayout];
            case name.startsWith('admin/'):
                return AdminLayout;
            case name === 'Dashboard':
                return StudioLayout;
            default:
                return AppLayout;
        }
    },
    setup({ el, App, props, plugin }) {
        const root = {
            render: () => h(UApp, () => [h(App, props), h(FlashToastListener)]),
        };
        const app = el === null ? createSSRApp(root) : createApp(root);

        app.use(plugin);
        app.use(ui);
        app.use(i18nVue, {
            lang: 'en',
            resolve: (lang) => languages[`../../lang/${lang}.json`] ?? {},
        });
        app.directive('focus', {
            mounted: (element: HTMLElement, shouldFocus) => {
                if (shouldFocus.value !== false) {
                    element.focus();
                }
            },
        });

        if (el !== null) {
            app.mount(el);
        }

        return app;
    },
    progress: {
        color: '#4B5563',
    },
});

initializeTheme();
