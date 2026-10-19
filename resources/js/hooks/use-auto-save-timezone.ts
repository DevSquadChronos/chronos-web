import { router } from '@inertiajs/react';
import { useEffect } from 'react';
import { resolveBrowserTimezone } from '@/lib/timezones';
import timezoneRoute from '@/routes/time/timezone';

export function useAutoSaveTimezone(
    organization: string,
    hasStoredTimezone: boolean,
): void {
    const browserTimezone = resolveBrowserTimezone();

    useEffect(() => {
        if (organization === '' || hasStoredTimezone) {
            return;
        }

        router.put(
            timezoneRoute.update.url({ organization }),
            { timezone: browserTimezone },
            { preserveScroll: true },
        );
    }, [browserTimezone, hasStoredTimezone, organization]);
}
