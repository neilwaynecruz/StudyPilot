import { createApp } from 'vue';
import { createPinia } from 'pinia';
import { init as initSentry } from '@sentry/vue';
import App from './App.vue';
import router from './router';
import { initTheme } from './composables/useTheme';
import '../css/app.css';

initTheme();

window.addEventListener('storage', (event) => {
    if (event.key === null || (event.key === 'studypilot_token' && event.oldValue !== event.newValue)) {
        window.location.reload();
    }
});

const app = createApp(App);
const dataset = document.documentElement.dataset;
const sentryDsn = dataset.sentryDsn || import.meta.env.VITE_SENTRY_DSN || '';
const sentryEnv = dataset.sentryEnv || import.meta.env.MODE || 'production';
const sentryRelease = dataset.sentryRelease || import.meta.env.VITE_SENTRY_RELEASE || undefined;

if (sentryDsn) {
    initSentry({
        app,
        dsn: sentryDsn,
        environment: sentryEnv,
        release: sentryRelease,
        sendDefaultPii: false,
        maxBreadcrumbs: 0,
        attachProps: false,
        // Send error locations only. Request URLs, Vue state and messages can contain private data.
        beforeSend({ event_id, timestamp, level, platform, release, environment, exception }) {
            if (!exception?.values?.length) return null;
            const values = exception.values.map(({ type, stacktrace }) => ({
                type: /^[\w.]+Error$/.test(type) ? type : 'Error',
                value: '[redacted]',
                stacktrace: {
                    frames: stacktrace?.frames?.map(({ filename, lineno, colno, function: fn }) => ({
                        filename: filename?.match(/^(?:https?:\/\/[\w.:-]+)?\/build\/assets\/[\w.-]+\.js(?=[?#]|$)/)?.[0],
                        lineno, colno, function: fn,
                    })),
                },
            }));
            return { event_id, timestamp, level, platform, release, environment, exception: { values } };
        },
    });
}

app.use(createPinia());
app.use(router);
app.mount('#app');
