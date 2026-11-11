import { Head, Link, router, usePage } from '@inertiajs/react';
import { BellRing, MonitorSmartphone, Plus, SearchX } from 'lucide-react';
import { useRef, useState } from 'react';
import AlertSheet from '@/components/alerts/alert-sheet';
import AlertsSkeletonRows from '@/components/alerts/alerts-skeleton-rows';
import AlertsTable from '@/components/alerts/alerts-table';
import AlertsToolbar from '@/components/alerts/alerts-toolbar';
import DeleteAlertDialog from '@/components/alerts/delete-alert-dialog';
import SectionEmptyState from '@/components/dashboard/section-empty-state';
import PaginationFooter from '@/components/pagination-footer';
import { Button } from '@/components/ui/button';
import { useDebouncedValue } from '@/hooks/use-debounced-value';
import { SHEET_VISIT } from '@/lib/alerts';
import { updateQuery } from '@/lib/query-string';
import type { QueryValue } from '@/lib/query-string';
import { create as alertsCreate, index as alertsIndex } from '@/routes/alerts';
import type { Organization } from '@/types';
import type {
    AlertRow,
    AlertStatusFilter,
    AlertTypeValue,
    AlertsPageProps,
} from '@/types/alerts';

const ONLY = ['alerts', 'filters'];

type PageProps = {
    organizations: Organization[];
    currentOrganizationId: number | null;
};

export default function Alerts({
    alerts,
    filters,
    counts,
    editor,
    formOptions,
}: Readonly<AlertsPageProps>) {
    const [status, setStatus] = useState<AlertStatusFilter>(filters.status);
    const [type, setType] = useState<AlertTypeValue | null>(filters.type);
    const [isFiltering, setIsFiltering] = useState(false);
    const [alertToDelete, setAlertToDelete] = useState<AlertRow | null>(null);
    const committedSearch = useRef(filters.search ?? '');

    const applyFilters = (updates: Record<string, QueryValue>) =>
        updateQuery(updates, 'page', ONLY, {
            onStart: () => setIsFiltering(true),
            onFinish: () => setIsFiltering(false),
        });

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

    const changeStatus = (next: AlertStatusFilter) => {
        setStatus(next);
        applyFilters({ status: next === 'all' ? null : next });
    };

    const changeType = (next: AlertTypeValue | null) => {
        setType(next);
        applyFilters({ type: next });
    };

    const clearFilters = () => {
        setStatus('all');
        setType(null);
        setSearch('');
        committedSearch.current = '';
        applyFilters({ status: null, type: null, search: null });
    };

    const { organizations, currentOrganizationId } = usePage<PageProps>().props;

    const organization = organizations.find(
        (candidate) => candidate.id === currentOrganizationId,
    );

    if (organization === undefined) {
        return null;
    }

    const listQuery: Record<string, string> = {
        ...(filters.status === 'all' ? {} : { status: filters.status }),
        ...(filters.type === null ? {} : { type: filters.type }),
        ...(filters.search ? { search: filters.search } : {}),
        ...(alerts.current_page > 1
            ? { page: String(alerts.current_page) }
            : {}),
    };

    const newAlertUrl = alertsCreate(
        { organization: organization.slug },
        { query: listQuery },
    ).url;

    const closeSheet = () =>
        router.visit(
            alertsIndex(
                { organization: organization.slug },
                { query: listQuery },
            ).url,
            { ...SHEET_VISIT, only: ['editor'] },
        );

    return (
        <>
            <Head title="Alerts" />

            <div className="flex flex-col gap-5 pt-7 pr-8 pb-7 pl-5 font-sans">
                <header className="flex flex-wrap items-start gap-4">
                    <div className="flex min-w-0 flex-col gap-1">
                        <h1 className="text-3xl/9 font-extrabold tracking-[-0.025em] text-foreground">
                            Alerts
                        </h1>
                        <p className="text-sm/5 font-medium text-pretty text-muted-foreground">
                            {`${counts.active} active · ${counts.paused} paused`}
                        </p>
                    </div>
                    <div className="ms-auto flex items-center gap-2">
                        <Button size="sm" asChild>
                            <Link href={newAlertUrl} {...SHEET_VISIT}>
                                <Plus aria-hidden="true" />
                                New alert
                            </Link>
                        </Button>
                    </div>
                </header>

                <AlertsToolbar
                    status={status}
                    onStatusChange={changeStatus}
                    type={type}
                    onTypeChange={changeType}
                    search={search}
                    onSearchChange={setSearch}
                />

                <AlertsTable
                    alerts={alerts.data}
                    organization={organization.slug}
                    query={listQuery}
                    onDelete={setAlertToDelete}
                    body={isFiltering ? <AlertsSkeletonRows /> : undefined}
                    footer={<PaginationFooter paginator={alerts} only={ONLY} />}
                    empty={
                        counts.all === 0 ? (
                            <SectionEmptyState
                                icon={BellRing}
                                framed={false}
                                title="No alerts yet"
                                body="Create an alert to remind people when a task runs long, nears its estimate or idle time builds up."
                                action={
                                    <Button variant="outline" size="sm" asChild>
                                        <Link
                                            href={newAlertUrl}
                                            {...SHEET_VISIT}
                                        >
                                            <Plus aria-hidden="true" />
                                            New alert
                                        </Link>
                                    </Button>
                                }
                            />
                        ) : (
                            <SectionEmptyState
                                icon={SearchX}
                                tone="no-results"
                                framed={false}
                                title="No alerts match"
                                body="Try another status, type or search."
                                action={
                                    <Button
                                        variant="ghost"
                                        size="sm"
                                        onClick={clearFilters}
                                    >
                                        Clear filters
                                    </Button>
                                }
                            />
                        )
                    }
                />

                <p className="flex items-start gap-2 text-[13px]/[18px] font-medium text-pretty text-muted-foreground">
                    <MonitorSmartphone
                        className="mt-px size-4 shrink-0 text-brand"
                        aria-hidden="true"
                    />
                    <span>
                        Alerts arrive as desktop app notifications. People who
                        are not running the desktop app don&apos;t receive them.
                    </span>
                </p>
            </div>

            {alertToDelete && (
                <DeleteAlertDialog
                    open
                    onOpenChange={(open) => !open && setAlertToDelete(null)}
                    organization={organization.slug}
                    alert={alertToDelete}
                />
            )}

            {editor && formOptions && (
                <AlertSheet
                    key={`${editor.mode}-${editor.alert.id ?? 'new'}`}
                    organization={organization.slug}
                    editor={editor}
                    formOptions={formOptions}
                    listQuery={listQuery}
                    onClose={closeSheet}
                />
            )}
        </>
    );
}

Alerts.layout = { fullWidth: true, scene: true };
