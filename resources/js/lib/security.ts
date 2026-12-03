import { router } from '@inertiajs/react';
import { Activity, Terminal, Usb } from 'lucide-react';
import type { LucideIcon } from 'lucide-react';
import { toast } from 'sonner';
import type {
    SecuritySeverity,
    SecurityStatus,
    SecurityType,
} from '@/types/security';

type BadgeVariant = 'red' | 'amber' | 'neutral' | 'orange' | 'green' | 'tint';

export const SEVERITY_BADGES: Record<
    SecuritySeverity,
    { label: string; variant: BadgeVariant }
> = {
    high: { label: 'High', variant: 'red' },
    medium: { label: 'Medium', variant: 'amber' },
    low: { label: 'Low', variant: 'neutral' },
};

export const STATUS_BADGES: Record<
    SecurityStatus,
    { label: string; variant: BadgeVariant }
> = {
    open: { label: 'Open', variant: 'orange' },
    reviewed: { label: 'Reviewed', variant: 'green' },
    dismissed: { label: 'Dismissed', variant: 'neutral' },
};

export const TYPE_BADGES: Record<
    SecurityType,
    { label: string; icon: LucideIcon }
> = {
    command: { label: 'Command', icon: Terminal },
    device: { label: 'Device', icon: Usb },
    pattern: { label: 'Pattern', icon: Activity },
};

export function formatEventTime(instant: string, timezone: string): string {
    return new Intl.DateTimeFormat('en-GB', {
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
        toast.error("Couldn't update the event. Try again.");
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
