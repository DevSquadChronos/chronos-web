import { Head, usePage } from '@inertiajs/react';
import { CalendarSearch, ShieldCheck } from 'lucide-react';
import SectionEmptyState from '@/components/dashboard/section-empty-state';
import PageHeader from '@/components/page-header';
import PaginationFooter from '@/components/pagination-footer';
import SecurityEventsTable from '@/components/security/security-events-table';
import { formatEventTime } from '@/lib/security';
import type { Organization } from '@/types';
import type { SecurityPageProps } from '@/types/security';

const ONLY = ['events', 'filters', 'typeCounts'];

type PageProps = {
    organizations: Organization[];
    currentOrganizationId: number | null;
};

export default function Security({
    events,
    summary,
    timezone,
}: Readonly<SecurityPageProps>) {
    const { organizations, currentOrganizationId } = usePage<PageProps>().props;
    const organization = organizations.find(
        (candidate) => candidate.id === currentOrganizationId,
    );

    if (organization === undefined) {
        return null;
    }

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
                    organization={organization.slug}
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
