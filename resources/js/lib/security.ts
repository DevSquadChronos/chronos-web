import { router } from '@inertiajs/react';
import { Activity, Terminal, Usb } from 'lucide-react';
import type { LucideIcon } from 'lucide-react';
import { toast } from 'sonner';
import i18next from '@/lib/i18n';
import type {
    SecuritySeverity,
    SecurityStatus,
    SecurityType,
} from '@/types/security';

type BadgeVariant = 'red' | 'amber' | 'neutral' | 'orange' | 'green' | 'tint';

export const SEVERITY_BADGES: Record<
    SecuritySeverity,
    { labelKey: string; variant: BadgeVariant }
> = {
    high: { labelKey: 'High', variant: 'red' },
    medium: { labelKey: 'Medium', variant: 'amber' },
    low: { labelKey: 'Low', variant: 'neutral' },
};

export const STATUS_BADGES: Record<
    SecurityStatus,
    { labelKey: string; variant: BadgeVariant }
> = {
    open: { labelKey: 'Open', variant: 'orange' },
    reviewed: { labelKey: 'Reviewed', variant: 'green' },
    dismissed: { labelKey: 'Dismissed', variant: 'neutral' },
};

export const TYPE_BADGES: Record<
    SecurityType,
    { labelKey: string; icon: LucideIcon }
> = {
    command: { labelKey: 'Command', icon: Terminal },
    device: { labelKey: 'Device', icon: Usb },
    pattern: { labelKey: 'Pattern', icon: Activity },
};

export function formatEventTime(
    instant: string,
    timezone: string,
    locale: string,
): string {
    return new Intl.DateTimeFormat(locale, {
        day: 'numeric',
        month: 'short',
        hour: '2-digit',
        minute: '2-digit',
        hour12: false,
        timeZone: timezone,
    }).format(new Date(instant));
}

const STATUS_RELOAD = ['events', 'summary', 'securityOpenEvents'];

/** A status change reloads the rows, the header summary and the sidebar count; a failure shows an error toast and reloads them instead of opening the error page. */
export function securityStatusVisit() {
    const fail = () => {
        toast.error(i18next.t("Couldn't update the event. Try again."));
        router.reload({ only: STATUS_RELOAD });

        return false;
    };

    return {
        preserveScroll: true,
        preserveState: true,
        only: STATUS_RELOAD,
        onHttpException: fail,
        onNetworkError: fail,
    };
}
