import { ShieldAlert, Users } from 'lucide-react';
import { MetricCard } from '@/components/dashboard/summary-metrics';
import { METRIC_HINTS } from '@/lib/reports';
import type { SuspiciousActivityReport } from '@/types/reports';

type Props = {
    readonly report: Readonly<SuspiciousActivityReport>;
};

function plural(count: number, singular: string, pluralForm?: string): string {
    return `${count} ${count === 1 ? singular : (pluralForm ?? `${singular}s`)}`;
}

export default function SuspiciousActivitySummary({ report }: Props) {
    return (
        <div className="grid grid-cols-1 gap-4 @min-[640px]:grid-cols-2">
            <MetricCard
                isFeatured
                label="Suspicious events"
                hint={METRIC_HINTS.suspicious}
                icon={ShieldAlert}
                value={String(report.totalEvents)}
                meta={`${plural(report.people.length, 'person', 'people')} involved`}
            />
            <MetricCard
                label="Events per user"
                icon={Users}
                value={
                    report.eventsPerUser === null
                        ? '—'
                        : report.eventsPerUser.toFixed(1)
                }
                meta={`Across ${plural(report.usersInScope, 'tracked user')}`}
            />
        </div>
    );
}
