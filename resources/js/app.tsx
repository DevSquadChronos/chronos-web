import '@/sentry';

import { createInertiaApp, router } from '@inertiajs/react';
import * as Sentry from '@sentry/react';
import { toast } from 'sonner';
import { Toaster } from '@/components/ui/sonner';
import { TooltipProvider } from '@/components/ui/tooltip';
import { initializeTheme } from '@/hooks/use-appearance';
import AppLayout from '@/layouts/app-layout';
import AuthLayout from '@/layouts/auth-layout';
import OrganizationSettingsLayout from '@/layouts/organization-settings/layout';
import SettingsLayout from '@/layouts/settings/layout';
import type { FlashToast } from '@/types/ui';

const appName = import.meta.env.VITE_APP_NAME || 'DevSquad Time Tracker';

router.on('flash', (event) => {
    const data = (event as CustomEvent).detail?.flash?.toast as
        | FlashToast
        | undefined;

    if (!data) {
        return;
    }

    toast[data.type](data.message);
});

void createInertiaApp({
    title: (title) => (title ? `${title} - ${appName}` : appName),
    layout: (name) => {
        switch (true) {
            case name.startsWith('auth/'):
            case name.startsWith('onboarding/'):
                return AuthLayout;
            case name.startsWith('invitations/'):
            case name.startsWith('errors/'):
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
    withApp(app) {
        return (
            <Sentry.ErrorBoundary
                fallback={
                    <div className="flex min-h-screen items-center justify-center p-6 text-center text-sm text-muted-foreground">
                        Something went wrong. Please reload the page.
                    </div>
                }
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
