import '../css/app.css';
import { createInertiaApp } from '@inertiajs/vue3';
import type { DefineComponent } from 'vue';
import { createApp, h } from 'vue';
import AppLayout from './layouts/AppLayout.vue';
import { listenForInstallPrompt } from './lib/install';
import { registerServiceWorker } from './lib/push';

listenForInstallPrompt();
registerServiceWorker();

const pages = import.meta.glob<{ default: DefineComponent }>('./pages/**/*.vue');

createInertiaApp({
    title: (title) => (title ? `${title} · Family Sync` : 'Family Sync'),
    resolve: async (name) => {
        const page = (await pages[`./pages/${name}.vue`]()).default;
        // Seiten ohne eigene Angabe laufen im Familien-Layout.
        if (page.layout === undefined) {
            page.layout = AppLayout;
        }
        return page;
    },
    setup({ el, App, props, plugin }) {
        createApp({ render: () => h(App, props) })
            .use(plugin)
            .mount(el);
    },
    progress: { color: '#1a1d29', delay: 200 },
});
