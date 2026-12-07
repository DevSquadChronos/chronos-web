import type { TFunction } from 'i18next';
import { useTranslation } from 'react-i18next';
import { useFormat } from '@/lib/format';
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

function occurrencesValue(
    event: SecurityEvent,
    timezone: string,
    locale: string,
    t: TFunction,
): string {
    if (event.occurrences === 1) {
        return '1';
    }

    return t('{{count}} · first {{first}}, last {{last}}', {
        count: event.occurrences,
        first: formatEventTime(event.startedAt, timezone, locale),
        last: formatEventTime(event.lastOccurredAt, timezone, locale),
    });
}

export default function SecurityEventDetails({ event, timezone }: Props) {
    const { t } = useTranslation();
    const { locale } = useFormat();
    const details: SecurityDetail[] = [
        { label: t('Computer'), value: event.computer ?? t('Not reported') },
        {
            label: t('Detected'),
            value: formatEventTime(event.startedAt, timezone, locale),
        },
        {
            label: t('Occurrences'),
            value: occurrencesValue(event, timezone, locale, t),
        },
        ...(event.statusChangedBy !== null && event.statusChangedAt !== null
            ? [
                  {
                      label:
                          event.status === 'open'
                              ? t('Reopened')
                              : t(STATUS_BADGES[event.status].labelKey),
                      value: `${event.statusChangedBy} · ${formatEventTime(event.statusChangedAt, timezone, locale)}`,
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
                            detail.label === t('Command') &&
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
