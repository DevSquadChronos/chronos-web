import * as Sentry from '@sentry/react';

/**
 * Browser-side Sentry initialisation.
 *
 * Imported for its side effect as the very first import of `app.tsx`, so the
 * SDK is installed before any application code can throw. Stays dormant unless
 * `VITE_SENTRY_ENABLED` is `true` and a DSN is configured, which keeps local
 * development free of noise by default.
 */
const dsn = import.meta.env.VITE_SENTRY_DSN;
const isEnabled = import.meta.env.VITE_SENTRY_ENABLED === 'true';

if (isEnabled && dsn) {
    Sentry.init({
        dsn,
        environment: import.meta.env.VITE_SENTRY_ENVIRONMENT,

        // Mirrors the backend's `SENTRY_SEND_DEFAULT_PII=false` default.
        dataCollection: {
            userInfo: false,
        },

        integrations: [
            Sentry.browserTracingIntegration(),
            Sentry.replayIntegration({
                maskAllText: true,
                blockAllMedia: true,
            }),
        ],

        // Propagate the trace header on same-origin requests so Inertia visits
        // and XHR calls stitch together with the Laravel transaction.
        tracesSampleRate: import.meta.env.PROD ? 0.2 : 1,
        tracePropagationTargets: [/^\//],

        replaysSessionSampleRate: import.meta.env.PROD ? 0.1 : 0,
        replaysOnErrorSampleRate: 1,
    });
}
