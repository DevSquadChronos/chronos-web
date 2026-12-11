import { ShieldAlert, Users } from 'lucide-react';
import { useTranslation } from 'react-i18next';
import { MetricCard } from '@/components/dashboard/summary-metrics';
import { useFormat } from '@/lib/format';
import { METRIC_HINTS } from '@/lib/reports';
import type { SuspiciousActivityReport } from '@/types/reports';

type Props = {
    readonly report: Readonly<SuspiciousActivityReport>;
};

export default function SuspiciousActivitySummary({ report }: Props) {
    const { t } = useTranslation();
    const { number } = useFormat();

    return (
        <div className="grid grid-cols-1 gap-4 @min-[640px]:grid-cols-2">
            <MetricCard
                isFeatured
                label={t('Suspicious events')}
                hint={{
                    label: t(METRIC_HINTS.suspicious.label),
                    text: t(METRIC_HINTS.suspicious.text),
                }}
                icon={ShieldAlert}
                value={number(report.totalEvents)}
                meta={t('{{count}} people involved', {
                    count: report.people.length,
                })}
            />
            <MetricCard
                label={t('Events per user')}
                icon={Users}
                value={
                    report.eventsPerUser === null
                        ? '—'
                        : number(report.eventsPerUser, {
                              minimumFractionDigits: 1,
                              maximumFractionDigits: 1,
                          })
                }
                meta={t('Across {{count}} tracked users', {
                    count: report.usersInScope,
                })}
            />
        </div>
    );
}
