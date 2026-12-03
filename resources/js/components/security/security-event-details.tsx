import { STATUS_BADGES, formatEventTime } from '@/lib/security';
import { cn } from '@/lib/utils';
import type {
    SecurityDetail,
    SecurityEventRow as SecurityEvent,
} from '@/types/security';

type Props = {
    readonly event: SecurityEvent;
    readonly timezone: string;
};

function occurrencesValue(event: SecurityEvent, timezone: string): string {
    if (event.occurrences === 1) {
        return '1';
    }

    return `${event.occurrences} · first ${formatEventTime(event.startedAt, timezone)}, last ${formatEventTime(event.lastOccurredAt, timezone)}`;
}

export default function SecurityEventDetails({ event, timezone }: Props) {
    const details: SecurityDetail[] = [
        { label: 'Computer', value: event.computer ?? 'Not reported' },
        {
            label: 'Detected',
            value: formatEventTime(event.startedAt, timezone),
        },
        { label: 'Occurrences', value: occurrencesValue(event, timezone) },
        ...(event.statusChangedBy !== null && event.statusChangedAt !== null
            ? [
                  {
                      label:
                          event.status === 'open'
                              ? 'Reopened'
                              : STATUS_BADGES[event.status].label,
                      value: `${event.statusChangedBy} · ${formatEventTime(event.statusChangedAt, timezone)}`,
                  },
              ]
            : []),
        ...event.details,
    ];

    return (
        <dl className="grid gap-x-8 gap-y-3 py-1 @2xl:grid-cols-2">
            {details.map((detail) => (
                <div
                    key={`${detail.label}-${detail.value}`}
                    className="flex min-w-0 flex-col gap-0.5"
                >
                    <dt className="text-xs/4 font-semibold text-muted-foreground">
                        {detail.label}
                    </dt>
                    <dd
                        className={cn(
                            'text-sm/5 font-medium break-words text-foreground',
                            detail.label === 'Command' &&
                                'font-mono text-[13px]',
                        )}
                    >
                        {detail.value}
                    </dd>
                </div>
            ))}
        </dl>
    );
}
