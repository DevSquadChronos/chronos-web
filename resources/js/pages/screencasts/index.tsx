import { Head, router, usePage } from '@inertiajs/react';
import { useEffect, useMemo, useState } from 'react';
import PageHeader from '@/components/page-header';
import PaginationFooter from '@/components/pagination-footer';
import DeleteCapturesDialog from '@/components/screencasts/delete-captures-dialog';
import HourGroup from '@/components/screencasts/hour-group';
import RangeSwitcher from '@/components/screencasts/range-switcher';
import ZoomControl from '@/components/screencasts/zoom-control';
import MemberSelect from '@/components/time/member-select';
import TimezoneSelect from '@/components/time/timezone-select';
import { Checkbox } from '@/components/ui/checkbox';
import { Tabs, TabsContent, TabsList, TabsTrigger } from '@/components/ui/tabs';
import { DEFAULT_ZOOM_LEVEL } from '@/lib/screencast-zoom';
import { resolveBrowserTimezone } from '@/lib/timezones';
import { index as screencastsIndex } from '@/routes/screencasts';
import timezoneRoute from '@/routes/time/timezone';
import type { Organization } from '@/types';
import type {
    CaptureGroup,
    CaptureResource,
    ScreencastsTab,
    ScreencastsPageProps,
    ScreencastsShortcut,
} from '@/types/screencasts';

type PageProps = {
    organizations: Organization[];
    currentOrganizationId: number | null;
};

function shiftDays(date: string, days: number): string {
    const [year, month, day] = date.split('-').map(Number);

    return new Date(Date.UTC(year, month - 1, day + days))
        .toISOString()
        .slice(0, 10);
}

function shiftMonth(date: string, months: number): string {
    const [year, month] = date.split('-').map(Number);

    return new Date(Date.UTC(year, month - 1 + months, 1))
        .toISOString()
        .slice(0, 10);
}

function groupByCaptureMoment(captures: CaptureResource[]): CaptureGroup[] {
    const moments = new Map<string, CaptureResource[]>();

    for (const capture of captures) {
        const existing = moments.get(capture.capturedAt);

        if (existing) {
            existing.push(capture);
        } else {
            moments.set(capture.capturedAt, [capture]);
        }
    }

    return Array.from(moments.entries()).map(([capturedAt, items]) => ({
        capturedAt,
        captures: [...items].sort(
            (a, b) => (a.displayIndex ?? 0) - (b.displayIndex ?? 0),
        ),
    }));
}

function groupByHour(
    captureGroups: CaptureGroup[],
): { key: string; groups: CaptureGroup[] }[] {
    const hours = new Map<string, CaptureGroup[]>();

    for (const group of captureGroups) {
        const key = group.capturedAt.slice(0, 13);
        const existing = hours.get(key);

        if (existing) {
            existing.push(group);
        } else {
            hours.set(key, [group]);
        }
    }

    return Array.from(hours.entries()).map(([key, groups]) => ({
        key,
        groups,
    }));
}

export default function ScreencastsIndex({
    members,
    selectedMemberId,
    viewerId,
    viewingSelf,
    canDeleteForViewedMember,
    view,
    rangeStart,
    rangeEnd,
    timeWindow,
    maxRangeDays,
    tab,
    filterCounts,
    captures,
    timezone,
    hasStoredTimezone,
}: Readonly<ScreencastsPageProps>) {
    const { organizations, currentOrganizationId } = usePage<PageProps>().props;
    const [selectedIds, setSelectedIds] = useState<ReadonlySet<number>>(
        () => new Set(),
    );
    const [zoomLevel, setZoomLevel] = useState(DEFAULT_ZOOM_LEVEL);

    const organization = organizations.find(
        (candidate) => candidate.id === currentOrganizationId,
    );

    const browserTimezone = resolveBrowserTimezone();

    useEffect(() => {
        if (organization === undefined || hasStoredTimezone || !viewingSelf) {
            return;
        }

        router.put(
            timezoneRoute.update.url({ organization: organization.slug }),
            { timezone: browserTimezone },
            { preserveScroll: true },
        );
    }, [browserTimezone, hasStoredTimezone, organization, viewingSelf]);

    const captureGroups = useMemo(
        () => groupByCaptureMoment(captures.data),
        [captures.data],
    );
    const hours = useMemo(() => groupByHour(captureGroups), [captureGroups]);
    const allCaptureIds = captures.data.map((capture) => capture.id);
    const visibleSelectedIds = allCaptureIds.filter((id) =>
        selectedIds.has(id),
    );
    const allCapturesChecked: boolean | 'indeterminate' =
        visibleSelectedIds.length === 0
            ? false
            : visibleSelectedIds.length === allCaptureIds.length
              ? true
              : 'indeterminate';
    const selectedCaptureCount = captureGroups.filter((group) =>
        group.captures.some((capture) => selectedIds.has(capture.id)),
    ).length;

    if (organization === undefined) {
        return null;
    }

    const goTo = (params: Record<string, string | number>) => {
        router.get(
            screencastsIndex({ organization: organization.slug }).url,
            { tab, member: selectedMemberId, ...params },
            {
                only: [
                    'captures',
                    'filterCounts',
                    'tab',
                    'view',
                    'rangeStart',
                    'rangeEnd',
                    'timeWindow',
                ],
                preserveState: true,
                preserveScroll: true,
            },
        );
    };

    const goToRange = (nextStart: string, nextEnd: string) => {
        setSelectedIds(new Set());

        goTo({ view: 'range', range_start: nextStart, range_end: nextEnd });
    };

    const goToShortcut = (shortcut: ScreencastsShortcut) => {
        if (shortcut.view === 'range') {
            goToRange(shortcut.start, shortcut.end);

            return;
        }

        setSelectedIds(new Set());
        goTo({ view: shortcut.view, date: shortcut.start });
    };

    const step = (direction: -1 | 1) => {
        setSelectedIds(new Set());

        if (view === 'month') {
            goTo({ view, date: shiftMonth(rangeStart, direction) });

            return;
        }

        const days = view === 'week' ? direction * 7 : direction;

        goTo({ view, date: shiftDays(rangeStart, days) });
    };

    const goToMember = (memberId: number | null) => {
        setSelectedIds(new Set());

        router.get(
            globalThis.location.pathname,
            { member: memberId ?? viewerId },
            { preserveScroll: true, preserveState: false },
        );
    };

    const goToTab = (nextTab: ScreencastsTab) => {
        goTo({
            view,
            ...(view === 'range'
                ? { range_start: rangeStart, range_end: rangeEnd }
                : { date: rangeStart }),
            ...timeWindow,
            tab: nextTab,
        });
    };

    const toggleCaptures = (captureIds: number[], selected: boolean) => {
        setSelectedIds((current) => {
            const next = new Set(current);

            for (const id of captureIds) {
                if (selected) {
                    next.add(id);
                } else {
                    next.delete(id);
                }
            }

            return next;
        });
    };

    const capturesPanel = (
        <div className="@container flex flex-col gap-6 rounded-xl border border-slate-200 bg-white p-5 dark:border-slate-700 dark:bg-slate-900">
            {hours.length === 0 && (
                <p className="py-12 text-center text-sm text-slate-500 dark:text-slate-400">
                    No captures for this period.
                </p>
            )}

            {hours.map((hour) => (
                <HourGroup
                    key={hour.key}
                    groups={hour.groups}
                    timezone={timezone}
                    zoomLevel={zoomLevel}
                    selectable={canDeleteForViewedMember}
                    selectedIds={selectedIds}
                    onSelectChange={toggleCaptures}
                />
            ))}

            <PaginationFooter paginator={captures} only={['captures']} />
        </div>
    );

    return (
        <>
            <Head title="Screencasts" />

            <PageHeader
                title="Screencasts"
                actions={
                    <>
                        {members !== null && (
                            <MemberSelect
                                members={members}
                                selectedMemberId={selectedMemberId}
                                viewingSelf={viewingSelf}
                                onSelect={goToMember}
                            />
                        )}

                        <TimezoneSelect
                            organization={organization.slug}
                            timezone={timezone}
                            readOnly={!viewingSelf}
                        />

                        <RangeSwitcher
                            view={view}
                            rangeStart={rangeStart}
                            rangeEnd={rangeEnd}
                            timezone={timezone}
                            maxRangeDays={maxRangeDays}
                            onRangeSelect={goToRange}
                            onShortcut={goToShortcut}
                            onStep={step}
                        />

                        {timeWindow !== null && (
                            <span className="inline-flex h-9 items-center gap-2 rounded-lg border border-slate-200 bg-white pr-1 pl-3 text-sm font-medium dark:border-slate-700 dark:bg-slate-900">
                                <span className="font-mono tabular-nums">
                                    {timeWindow.from} – {timeWindow.to}
                                </span>
                                <button
                                    type="button"
                                    onClick={() =>
                                        goTo({ view: 'day', date: rangeStart })
                                    }
                                    className="rounded-md px-2 py-1 text-xs font-bold text-slate-500 hover:bg-slate-100 hover:text-slate-900 dark:text-slate-400 dark:hover:bg-slate-800 dark:hover:text-white"
                                >
                                    Whole day
                                </button>
                            </span>
                        )}
                    </>
                }
            />

            <Tabs
                value={tab}
                onValueChange={(value) => goToTab(value as ScreencastsTab)}
                className="gap-[18px]"
            >
                <div className="flex flex-wrap items-center justify-between gap-3">
                    <TabsList>
                        <TabsTrigger value="all">
                            All ({filterCounts.all})
                        </TabsTrigger>
                        <TabsTrigger value="low_activity">
                            Low activity ({filterCounts.lowActivity})
                        </TabsTrigger>
                    </TabsList>
                    <ZoomControl
                        level={zoomLevel}
                        onLevelChange={setZoomLevel}
                    />
                </div>

                {canDeleteForViewedMember && (
                    <div className="flex min-h-8 items-center gap-3">
                        <div className="flex items-center gap-2">
                            <Checkbox
                                id="select-all-captures"
                                checked={allCapturesChecked}
                                disabled={allCaptureIds.length === 0}
                                onCheckedChange={(checked) =>
                                    toggleCaptures(
                                        allCaptureIds,
                                        checked !== false,
                                    )
                                }
                            />
                            <label
                                htmlFor="select-all-captures"
                                className="whitespace-nowrap text-slate-600 dark:text-slate-300"
                            >
                                Select all
                            </label>
                        </div>

                        {visibleSelectedIds.length > 0 && (
                            <>
                                <span className="text-sm whitespace-nowrap text-slate-500 tabular-nums dark:text-slate-400">
                                    {selectedCaptureCount} selected
                                </span>
                                <DeleteCapturesDialog
                                    organization={organization.slug}
                                    memberId={selectedMemberId}
                                    selectedIds={visibleSelectedIds}
                                    selectedCaptureCount={selectedCaptureCount}
                                    onDeleted={() => setSelectedIds(new Set())}
                                />
                            </>
                        )}
                    </div>
                )}

                <TabsContent value="all">{capturesPanel}</TabsContent>
                <TabsContent value="low_activity">{capturesPanel}</TabsContent>
            </Tabs>
        </>
    );
}
