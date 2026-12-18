import '@/sentry';

import { createInertiaApp, router } from '@inertiajs/react';
import { configureEcho } from '@laravel/echo-react';
import * as Sentry from '@sentry/react';
import { toast } from 'sonner';
import { Toaster } from '@/components/ui/sonner';
import { TooltipProvider } from '@/components/ui/tooltip';
import { initializeTheme } from '@/hooks/use-appearance';
import AppLayout from '@/layouts/app-layout';
import AuthLayout from '@/layouts/auth-layout';
import OrganizationSettingsLayout from '@/layouts/organization-settings/layout';
import SettingsLayout from '@/layouts/settings/layout';
import i18n, { applyLocale } from '@/lib/i18n';
import type { FlashToast } from '@/types/ui';

const appName = import.meta.env.VITE_APP_NAME || 'DevSquad Time Tracker';

configureEcho({
    broadcaster: 'reverb',
    key: import.meta.env.VITE_REVERB_APP_KEY,
    wsHost: import.meta.env.VITE_REVERB_HOST,
    wsPort: import.meta.env.VITE_REVERB_PORT,
    wssPort: import.meta.env.VITE_REVERB_PORT,
    forceTLS: import.meta.env.VITE_REVERB_SCHEME === 'https',
    enabledTransports: ['ws', 'wss'],
});

router.on('flash', (event) => {
    const data = (event as CustomEvent).detail?.flash?.toast as
        | FlashToast
        | undefined;

    if (!data) {
        return;
    }

    toast[data.type](data.message, { description: data.description });
});

// `navigate` is skipped when a visit replaces the current history entry (a redirect back to
// the same URL, which is what saving the language does), so `success` covers those visits.
const syncLocale = (
    event: CustomEvent<{ page: { props: { locale?: unknown } } }>,
) => {
    const locale = event.detail.page.props.locale;

    if (typeof locale === 'string') {
        applyLocale(locale);
    }
};

router.on('navigate', syncLocale);
router.on('success', syncLocale);

void createInertiaApp({
    title: (title) => (title ? `${title} - ${appName}` : appName),
    layout: (name) => {
        switch (true) {
            case name.startsWith('auth/'):
            case name.startsWith('onboarding/'):
            case name.startsWith('jira/'):
                return AuthLayout;
            case name.startsWith('invitations/'):
            case name.startsWith('errors/'):
            case name === 'welcome':
            case name.startsWith('docs/'):
                return [];
            case name.startsWith('organization-settings/'):
                return [AppLayout, OrganizationSettingsLayout];
            case name.startsWith('settings/'):
                return [AppLayout, SettingsLayout];
            default:
                return AppLayout;
        }
    },
    strictMode: true,
    withApp(app, { page }) {
        applyLocale(page.props.locale);

        return (
            <Sentry.ErrorBoundary
                fallback={() => (
                    <div className="flex min-h-screen items-center justify-center p-6 text-center text-sm text-muted-foreground">
                        {i18n.t(
                            'Something went wrong. Please reload the page.',
                        )}
                    </div>
                )}
            >
                <TooltipProvider delayDuration={0}>
                    {app}
                    <Toaster position="top-right" />
                </TooltipProvider>
            </Sentry.ErrorBoundary>
        );
    },
    progress: {
        color: '#4B5563',
    },
});

initializeTheme();
