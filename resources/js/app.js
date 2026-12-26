import { createApp } from 'vue';
import { createPinia } from 'pinia';
import {
    browserTracingIntegration,
    consoleLoggingIntegration,
    init as initSentry,
    replayIntegration,
} from '@sentry/vue';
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
const isProd = sentryEnv === 'production';

if (sentryDsn) {
    initSentry({
        app,
        dsn: sentryDsn,
        environment: sentryEnv,
        release: sentryRelease,
        sendDefaultPii: false,
        integrations: [
            browserTracingIntegration({ router }),
            replayIntegration(),
            consoleLoggingIntegration({ levels: ['warn', 'error'] }),
        ],
        tracesSampleRate: isProd ? 0.1 : 1.0,
        tracePropagationTargets: [
            'localhost',
            '127.0.0.1',
            /^\//,
            /^https:\/\/studypilot-76yh\.onrender\.com\/api/,
        ],
        // Keep prod session replays attached to errors so free-tier quota isn't spent on idle sessions
        replaysSessionSampleRate: isProd ? 0.0 : 0.1,
        replaysOnErrorSampleRate: 1.0,
    });
}

app.use(createPinia());
app.use(router);
app.mount('#app');
