import { Head } from '@inertiajs/react';
import { CalendarSearch, ShieldCheck } from 'lucide-react';
import SectionEmptyState from '@/components/dashboard/section-empty-state';
import PageHeader from '@/components/page-header';
import PaginationFooter from '@/components/pagination-footer';
import SecurityEventsTable from '@/components/security/security-events-table';
import { formatEventTime } from '@/lib/security';
import type { SecurityPageProps } from '@/types/security';

const ONLY = ['events', 'filters', 'typeCounts'];

export default function Security({
    events,
    summary,
    timezone,
}: Readonly<SecurityPageProps>) {
    const description =
        summary.lastEventAt === null
            ? 'Suspicious commands, external devices and unusual activity on tracked computers'
            : `${summary.open} open · ${summary.openHigh} high severity · last event ${formatEventTime(summary.lastEventAt, timezone)}`;

    return (
        <>
            <Head title="Security" />

            <div className="flex flex-col gap-4">
                <PageHeader title="Security" description={description} />

                <SecurityEventsTable
                    events={events.data}
                    timezone={timezone}
                    footer={<PaginationFooter paginator={events} only={ONLY} />}
                    empty={
                        summary.lastEventAt === null ? (
                            <SectionEmptyState
                                icon={ShieldCheck}
                                framed={false}
                                title="No security events"
                                body="Nothing suspicious was detected. New events show up here as soon as they are detected."
                            />
                        ) : (
                            <SectionEmptyState
                                icon={CalendarSearch}
                                tone="no-results"
                                framed={false}
                                title="No events in this period"
                                body="Pick a longer period to see older events."
                            />
                        )
                    }
                />
            </div>
        </>
    );
}

Security.layout = { scene: true };
