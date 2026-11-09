import inertia from '@inertiajs/vite';
import { wayfinder } from '@laravel/vite-plugin-wayfinder';
import { sentryVitePlugin } from '@sentry/vite-plugin';
import tailwindcss from '@tailwindcss/vite';
import react from '@vitejs/plugin-react';
import laravel from 'laravel-vite-plugin';
import { defineConfig, loadEnv } from 'vite';

export default defineConfig(({ mode }) => {
    const env = loadEnv(mode, process.cwd(), '');

    // Source maps are only generated and uploaded when a Sentry auth token is
    // available, so ordinary local builds stay fast and never leak sources.
    const uploadsSourceMaps = Boolean(env.SENTRY_AUTH_TOKEN);

    return {
        build: {
            sourcemap: uploadsSourceMaps ? 'hidden' : false,
        },
        plugins: [
            laravel({
                input: ['resources/css/app.css', 'resources/js/app.tsx'],
                refresh: true,
            }),
            inertia(),
            react({
                babel: {
                    plugins: ['babel-plugin-react-compiler'],
                },
            }),
            tailwindcss(),
            wayfinder({
                formVariants: true,
            }),
            ...(uploadsSourceMaps
                ? [
                      sentryVitePlugin({
                          org: env.SENTRY_ORG || 'devsquad',
                          project: env.SENTRY_PROJECT || 'dtt-admin',
                          authToken: env.SENTRY_AUTH_TOKEN,
                          release: { name: env.SENTRY_RELEASE || undefined },
                      }),
                  ]
                : []),
        ],
    };
});
