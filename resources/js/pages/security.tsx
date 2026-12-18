import { Head, usePage } from '@inertiajs/react';
import {
    CalendarSearch,
    SearchX,
    ShieldCheck,
    TriangleAlert,
} from 'lucide-react';
import { useRef, useState } from 'react';
import type { ReactNode } from 'react';
import { useTranslation } from 'react-i18next';
import SectionEmptyState from '@/components/dashboard/section-empty-state';
import PageHeader from '@/components/page-header';
import PaginationFooter from '@/components/pagination-footer';
import SecurityEventsTable from '@/components/security/security-events-table';
import SecurityExportLink from '@/components/security/security-export-link';
import SecurityToolbar from '@/components/security/security-toolbar';
import { Button } from '@/components/ui/button';
import { useDebouncedValue } from '@/hooks/use-debounced-value';
import { useFormat } from '@/lib/format';
import { updateQuery } from '@/lib/query-string';
import type { QueryValue } from '@/lib/query-string';
import { formatEventTime } from '@/lib/security';
import type { Organization } from '@/types';
import type {
    SecurityPageProps,
    SecurityPeriod,
    SecuritySort,
    SecurityStatus,
    SecurityType,
} from '@/types/security';

const ONLY = ['events', 'filters', 'typeCounts'];

type PageProps = {
    organizations: Organization[];
    currentOrganizationId: number | null;
};

export default function Security({
    events,
    filters,
    typeCounts,
    summary,
    people,
    timezone,
}: Readonly<SecurityPageProps>) {
    const { t } = useTranslation();
    const { locale } = useFormat();
    const [type, setType] = useState<SecurityType | null>(filters.type);
    const [person, setPerson] = useState<string | null>(
        filters.person === null ? null : String(filters.person),
    );
    const [status, setStatus] = useState<SecurityStatus | null>(filters.status);
    const [isFiltering, setIsFiltering] = useState(false);
    const [loadFailed, setLoadFailed] = useState(false);
    const committedSearch = useRef(filters.search ?? '');

    const applyFilters = (
        updates: Record<string, QueryValue>,
        resetPage = true,
    ) => {
        setLoadFailed(false);
        updateQuery(updates, resetPage ? 'page' : null, ONLY, {
            onStart: () => setIsFiltering(true),
            onFinish: () => setIsFiltering(false),
            onFailure: () => setLoadFailed(true),
        });
    };

    const [search, setSearch] = useDebouncedValue(
        filters.search ?? '',
        (value) => {
            if (value === committedSearch.current) {
                return;
            }

            committedSearch.current = value;
            applyFilters({ search: value || null });
        },
    );

    const changeType = (next: SecurityType | null) => {
        setType(next);
        applyFilters({ type: next });
    };

    const changePerson = (next: string | null) => {
        setPerson(next);
        applyFilters({ person: next });
    };

    const changeStatus = (next: SecurityStatus | null) => {
        setStatus(next);
        applyFilters({ status: next });
    };

    const changePeriod = (period: SecurityPeriod) =>
        applyFilters({
            period: period === 'last-7-days' ? null : period,
            start: null,
            end: null,
        });

    const changeRange = (start: string, end: string) =>
        applyFilters({ period: 'range', start, end });

    const changeSort = (column: SecuritySort) => {
        const direction =
            column === filters.sort && filters.direction === 'desc'
                ? 'asc'
                : 'desc';
        const isDefault = column === 'time' && direction === 'desc';

        applyFilters(
            {
                sort: isDefault ? null : column,
                direction: isDefault ? null : direction,
            },
            false,
        );
    };

    const clearFilters = () => {
        setType(null);
        setPerson(null);
        setStatus(null);
        setSearch('');
        committedSearch.current = '';
        applyFilters({ type: null, person: null, status: null, search: null });
    };

    const { organizations, currentOrganizationId } = usePage<PageProps>().props;
    const organization = organizations.find(
        (candidate) => candidate.id === currentOrganizationId,
    );

    if (organization === undefined) {
        return null;
    }

    const hasFilters =
        filters.type !== null ||
        filters.person !== null ||
        filters.status !== null ||
        filters.search !== null;

    const description =
        summary.lastEventAt === null
            ? t(
                  'Suspicious commands, external devices and unusual activity on tracked computers',
              )
            : t(
                  '{{open}} open · {{high}} high severity · last event {{time}}',
                  {
                      open: summary.open,
                      high: summary.openHigh,
                      time: formatEventTime(
                          summary.lastEventAt,
                          timezone,
                          locale,
                      ),
                  },
              );

    let empty: ReactNode;

    if (summary.lastEventAt === null) {
        empty = (
            <SectionEmptyState
                icon={ShieldCheck}
                framed={false}
                title={t('No security events')}
                body={t(
                    'Nothing suspicious was detected. New events show up here as soon as they are detected.',
                )}
            />
        );
    } else if (hasFilters) {
        empty = (
            <SectionEmptyState
                icon={SearchX}
                tone="no-results"
                framed={false}
                title={t('No events match')}
                body={t('Try another type, person, status or search.')}
                action={
                    <Button variant="ghost" size="sm" onClick={clearFilters}>
                        {t('Clear filters')}
                    </Button>
                }
            />
        );
    } else {
        empty = (
            <SectionEmptyState
                icon={CalendarSearch}
                tone="no-results"
                framed={false}
                title={t('No events in this period')}
                body={t('Pick a longer period to see older events.')}
            />
        );
    }

    return (
        <>
            <Head title={t('Security')} />

            <div className="flex flex-col gap-4">
                <PageHeader
                    title={t('Security')}
                    description={description}
                    actions={
                        <SecurityExportLink organization={organization.slug} />
                    }
                />

                <SecurityToolbar
                    filters={filters}
                    timezone={timezone}
                    typeCounts={typeCounts}
                    people={people}
                    type={type}
                    person={person}
                    status={status}
                    search={search}
                    onPeriodChange={changePeriod}
                    onRangeChange={changeRange}
                    onTypeChange={changeType}
                    onPersonChange={changePerson}
                    onStatusChange={changeStatus}
                    onSearchChange={setSearch}
                />

                <SecurityEventsTable
                    events={events.data}
                    organization={organization.slug}
                    timezone={timezone}
                    sort={filters.sort}
                    direction={filters.direction}
                    onSort={changeSort}
                    loading={isFiltering}
                    failure={
                        loadFailed ? (
                            <SectionEmptyState
                                icon={TriangleAlert}
                                tone="no-results"
                                framed={false}
                                title={t("Couldn't load security events")}
                                body={t('Check your connection and try again.')}
                                action={
                                    <Button
                                        variant="outline"
                                        size="sm"
                                        onClick={() => applyFilters({}, false)}
                                    >
                                        {t('Try again')}
                                    </Button>
                                }
                            />
                        ) : undefined
                    }
                    empty={empty}
                    footer={<PaginationFooter paginator={events} only={ONLY} />}
                />
            </div>
        </>
    );
}

Security.layout = { scene: true };
