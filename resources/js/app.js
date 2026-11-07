import '../css/app.css';
import './bootstrap';

import { createInertiaApp } from '@inertiajs/vue3';
import * as Sentry from '@sentry/vue';
import { resolvePageComponent } from 'laravel-vite-plugin/inertia-helpers';
import { createApp, h } from 'vue';
import { ZiggyVue } from '../../vendor/tightenco/ziggy';
import GlobalNotice from './Components/Account/GlobalNotice.vue';
import { focusFirstInvalidOnError } from './utils/forms';
import { showNoticeOnException } from './utils/globalNotice';

const appName = import.meta.env.VITE_APP_NAME || 'ggdeals';

createInertiaApp({
    title: (title) => `${title} - ${appName}`,
    resolve: (name) =>
        resolvePageComponent(
            `./Pages/${name}.vue`,
            import.meta.glob('./Pages/**/*.vue'),
        ),
    setup({ el, App, props, plugin }) {
        const app = createApp({
            render: () => [h(App, props), h(GlobalNotice)],
        });

        if (import.meta.env.VITE_SENTRY_DSN) {
            Sentry.init({
                app,
                dsn: import.meta.env.VITE_SENTRY_DSN,
                environment: import.meta.env.MODE,
            });
        }

        focusFirstInvalidOnError();
        showNoticeOnException();

        return app.use(plugin).use(ZiggyVue).mount(el);
    },
    progress: {
        color: '#B8F23A',
    },
});
