import { defineConfig, loadEnv } from 'vite';
import laravel from 'laravel-vite-plugin';
import vue from '@vitejs/plugin-vue';
import tailwindcss from '@tailwindcss/vite';
import { sentryVitePlugin } from '@sentry/bundler-plugins/vite';

export default defineConfig(({ mode }) => {
    const env = loadEnv(mode, process.cwd(), '');
    const sentryAuthToken = env.SENTRY_AUTH_TOKEN || process.env.SENTRY_AUTH_TOKEN;
    const sentryRelease = env.SENTRY_RELEASE || process.env.SENTRY_RELEASE || process.env.RENDER_GIT_COMMIT;

    return {
        plugins: [
            laravel({
                input: ['resources/css/app.css', 'resources/js/app.js'],
                refresh: true,
            }),
            vue({
                template: {
                    transformAssetUrls: {
                        base: null,
                        includeAbsolute: false,
                    },
                },
            }),
            tailwindcss(),
            // Keep Sentry last so source maps cover the final bundle; auto-deletes .map files after upload
            ...(sentryAuthToken
                ? [
                      sentryVitePlugin({
                          org: 'prism-0a',
                          project: 'studypilot-frontend',
                          authToken: sentryAuthToken,
                          release: sentryRelease ? { name: sentryRelease } : undefined,
                      }),
                  ]
                : []),
        ],
        resolve: {
            alias: {
                '@': '/resources/js',
            },
        },
        server: {
            watch: {
                ignored: ['**/storage/framework/views/**'],
            },
        },
    };
});
