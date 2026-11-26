import { Head, router, usePage } from '@inertiajs/react';
import { Filter, Monitor, Trash2, UserIcon } from 'lucide-react';
import { useEffect, useMemo, useState } from 'react';
import { toast } from 'sonner';
import SectionEmptyState from '@/components/dashboard/section-empty-state';
import InfoTip from '@/components/info-tip';
import PageHeader from '@/components/page-header';
import PaginationFooter from '@/components/pagination-footer';
import ActivityBar from '@/components/screencasts/activity-bar';
import DeleteCapturesDialog, {
    DANGER_TRIGGER_CLASS_NAME,
} from '@/components/screencasts/delete-captures-dialog';
import type { DeleteContext } from '@/components/screencasts/delete-captures-dialog';
import HourGroup from '@/components/screencasts/hour-group';
import RangeSwitcher from '@/components/screencasts/range-switcher';
import ScreencastViewer from '@/components/screencasts/screencast-viewer';
import ZoomControl from '@/components/screencasts/zoom-control';
import MemberSelect from '@/components/time/member-select';
import TimezoneSelect from '@/components/time/timezone-select';
import { Button } from '@/components/ui/button';
import { Checkbox } from '@/components/ui/checkbox';
import { Skeleton } from '@/components/ui/skeleton';
import { Tabs, TabsContent, TabsList, TabsTrigger } from '@/components/ui/tabs';
import { formatDashboardDuration } from '@/lib/dashboard';
import { dateTimeFormat } from '@/lib/date-time-format';
import { METRIC_HINTS } from '@/lib/reports';
import { DEFAULT_ZOOM_LEVEL, ZOOM_LEVELS } from '@/lib/screencast-zoom';
import { resolveBrowserTimezone } from '@/lib/timezones';
import { cn } from '@/lib/utils';
import {
    index as screencastsIndex,
    restore as screencastsRestore,
} from '@/routes/screencasts';
import timezoneRoute from '@/routes/time/timezone';
import type { Organization } from '@/types';
import type {
    CaptureGroup,
    CaptureResource,
    ScreencastsDeletedFlash,
    ScreencastsTab,
    ScreencastsPageProps,
    ScreencastsShortcut,
    ScreencastsView,
} from '@/types/screencasts';

const PAGE_RELOAD_ONLY = [
    'captures',
    'filterCounts',
    'tab',
    'view',
    'rangeStart',
    'rangeEnd',
    'timeWindow',
    'trackedSeconds',
    'activityPeaks',
];

const TIMEZONE_SELECT_CLASSES =
    'h-10 w-[220px] max-w-full gap-3 rounded-full border-input bg-card pr-3 pl-4 font-medium text-foreground [&>span>svg]:hidden';

const FILTER_TAB_CLASSES =
    'group/filter h-9 flex-none gap-1.5 rounded-full px-3 py-0 text-sm/5 font-semibold text-muted-foreground hover:bg-accent/60 hover:text-foreground dark:text-muted-foreground data-[state=active]:bg-accent data-[state=active]:text-brand dark:data-[state=active]:bg-accent dark:data-[state=active]:text-brand';

const FILTER_COUNT_CLASSES =
    'rounded-full bg-secondary px-1.5 font-mono text-xs/[18px] font-medium tabular-nums group-data-[state=active]/filter:bg-transparent';

const MONTHS = [
    'Jan',
    'Feb',
    'Mar',
    'Apr',
    'May',
    'Jun',
    'Jul',
    'Aug',
    'Sep',
    'Oct',
    'Nov',
    'Dec',
];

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

function formatPeriodLabel(rangeStart: string, rangeEnd: string): string {
    const [startYear, startMonth, startDay] = rangeStart.split('-').map(Number);
    const [endYear, endMonth, endDay] = rangeEnd.split('-').map(Number);
    const endLabel = `${endDay} ${MONTHS[endMonth - 1]} ${endYear}`;

    if (rangeStart === rangeEnd) {
        return endLabel;
    }

    if (startYear !== endYear) {
        return `${startDay} ${MONTHS[startMonth - 1]} ${startYear} – ${endLabel}`;
    }

    if (startMonth !== endMonth) {
        return `${startDay} ${MONTHS[startMonth - 1]} – ${endLabel}`;
    }

    return `${startDay} – ${endLabel}`;
}

function localDateOf(capturedAt: string, timezone: string): string {
    return dateTimeFormat('en-CA', {
        year: 'numeric',
        month: '2-digit',
        day: '2-digit',
        timeZone: timezone,
    }).format(new Date(capturedAt));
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

function localHourOf(capturedAt: string, timezone: string): string {
    return dateTimeFormat('en-CA', {
        year: 'numeric',
        month: '2-digit',
        day: '2-digit',
        hour: '2-digit',
        hourCycle: 'h23',
        timeZone: timezone,
    }).format(new Date(capturedAt));
}

function groupByHour(
    captureGroups: CaptureGroup[],
    timezone: string,
): { key: string; groups: CaptureGroup[] }[] {
    const hours = new Map<string, CaptureGroup[]>();

    for (const group of captureGroups) {
        const key = localHourOf(group.capturedAt, timezone);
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
    memberName,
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
    trackedSeconds,
    activityPeaks,
    captures,
    timezone,
    hasStoredTimezone,
}: Readonly<ScreencastsPageProps>) {
    const { organizations, currentOrganizationId } = usePage<PageProps>().props;
    const [selectedIds, setSelectedIds] = useState<ReadonlySet<number>>(
        () => new Set(),
    );
    const [zoomLevel, setZoomLevel] = useState(DEFAULT_ZOOM_LEVEL);
    const [viewerIndex, setViewerIndex] = useState<number | null>(null);
    const [isLoading, setIsLoading] = useState(false);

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
    const hours = useMemo(
        () => groupByHour(captureGroups, timezone),
        [captureGroups, timezone],
    );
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
    const selectedGroups = captureGroups.filter((group) =>
        group.captures.some((capture) => selectedIds.has(capture.id)),
    );
    const periodLabel = formatPeriodLabel(rangeStart, rangeEnd);

    if (organization === undefined) {
        return null;
    }

    const goTo = (params: Record<string, string | number>) => {
        setViewerIndex(null);

        router.get(
            screencastsIndex({ organization: organization.slug }).url,
            { tab, member: selectedMemberId, ...params },
            {
                only: PAGE_RELOAD_ONLY,
                preserveState: true,
                preserveScroll: true,
                onStart: () => setIsLoading(true),
                onFinish: () => setIsLoading(false),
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

    const goToView = (nextView: Exclude<ScreencastsView, 'range'>) => {
        setSelectedIds(new Set());
        goTo({ view: nextView, date: rangeStart });
    };

    const goToMember = (memberId: number | null) => {
        setSelectedIds(new Set());
        setViewerIndex(null);

        router.get(
            globalThis.location.pathname,
            { member: memberId ?? viewerId },
            {
                preserveScroll: true,
                preserveState: false,
                onStart: () => setIsLoading(true),
                onFinish: () => setIsLoading(false),
            },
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

    const openViewer = (capturedAt: string) => {
        setViewerIndex(
            captureGroups.findIndex((group) => group.capturedAt === capturedAt),
        );
    };

    const peakFor = (capturedAt: string) =>
        activityPeaks[localDateOf(capturedAt, timezone)];

    const handleDeleted = (flash: ScreencastsDeletedFlash, after: number) => {
        const openGroup =
            viewerIndex === null ? undefined : captureGroups[viewerIndex];

        setSelectedIds(new Set());

        if (
            openGroup?.captures.some((capture) =>
                flash.ids.includes(capture.id),
            )
        ) {
            setViewerIndex(null);
        }

        toast(
            flash.count === 1
                ? 'Screencast deleted'
                : `${flash.count} screencasts deleted`,
            {
                description: `${formatDashboardDuration(Math.max(0, trackedSeconds - after))} removed from ${periodLabel}. Total is now ${formatDashboardDuration(after)}.`,
                duration: 8000,
                action: {
                    label: 'Undo',
                    onClick: () =>
                        router.post(
                            screencastsRestore.url({
                                organization: organization.slug,
                            }),
                            { ids: flash.ids, member: selectedMemberId },
                            { only: PAGE_RELOAD_ONLY, preserveScroll: true },
                        ),
                },
            },
        );
    };

    const deleteContext: DeleteContext = {
        organization: organization.slug,
        memberId: selectedMemberId,
        memberName,
        periodLabel,
        trackedSeconds,
        reloadOnly: PAGE_RELOAD_ONLY,
        onDeleted: handleDeleted,
    };

    const openGroup =
        viewerIndex === null ? undefined : captureGroups[viewerIndex];
    const showSelectionRow =
        canDeleteForViewedMember && !isLoading && allCaptureIds.length > 0;

    const capturesPanel = (
        <div className="flex flex-col gap-5">
            {isLoading && (
                <div
                    className={cn('grid gap-4', ZOOM_LEVELS[zoomLevel].grid)}
                    aria-busy="true"
                    aria-label="Loading screencasts"
                >
                    {Array.from({ length: 8 }, (_, index) => (
                        <div key={index} className="flex flex-col gap-2">
                            <Skeleton className="aspect-[16/10] w-full" />
                            <Skeleton className="h-3 w-16" />
                        </div>
                    ))}
                </div>
            )}

            {!isLoading && hours.length === 0 && tab === 'all' && (
                <SectionEmptyState
                    icon={Monitor}
                    title="No screencasts"
                    body="Screencasts are captured at regular intervals while the tracker runs."
                />
            )}

            {!isLoading && hours.length === 0 && tab === 'low_activity' && (
                <SectionEmptyState
                    icon={Filter}
                    tone="no-results"
                    title="Nothing flagged"
                    body="No screencasts in this period match this filter."
                    action={
                        <Button
                            variant="ghost"
                            size="sm"
                            onClick={() => goToTab('all')}
                        >
                            Show all
                        </Button>
                    }
                />
            )}

            {!isLoading &&
                hours.map((hour) => (
                    <HourGroup
                        key={hour.key}
                        groups={hour.groups}
                        timezone={timezone}
                        showDate={rangeStart !== rangeEnd}
                        zoomLevel={zoomLevel}
                        selectable={canDeleteForViewedMember}
                        selectedIds={selectedIds}
                        deleteContext={deleteContext}
                        peakFor={peakFor}
                        onSelectChange={toggleCaptures}
                        onOpen={openViewer}
                    />
                ))}

            <PaginationFooter paginator={captures} only={PAGE_RELOAD_ONLY} />
        </div>
    );

    return (
        <div className="flex flex-col gap-5">
            <Head title="Screencasts" />

            <PageHeader
                title="Screencasts"
                badges={
                    <InfoTip label={METRIC_HINTS.screencasts.label}>
                        {METRIC_HINTS.screencasts.text}
                    </InfoTip>
                }
                description={`${memberName} · ${periodLabel} · ${formatDashboardDuration(trackedSeconds)} tracked`}
                actions={
                    <>
                        {members !== null && (
                            <MemberSelect
                                members={members}
                                selectedMemberId={selectedMemberId}
                                viewingSelf={viewingSelf}
                                onSelect={goToMember}
                                className="h-10 gap-2 rounded-2xl border-input bg-card px-4 text-[13px]/[13px] font-semibold text-foreground"
                                triggerIcon={
                                    <UserIcon className="size-4 shrink-0 text-muted-foreground" />
                                }
                            />
                        )}

                        <TimezoneSelect
                            organization={organization.slug}
                            timezone={timezone}
                            readOnly={!viewingSelf}
                            className={TIMEZONE_SELECT_CLASSES}
                        />

                        <RangeSwitcher
                            view={view}
                            label={periodLabel}
                            rangeStart={rangeStart}
                            rangeEnd={rangeEnd}
                            timezone={timezone}
                            maxRangeDays={maxRangeDays}
                            onRangeSelect={goToRange}
                            onShortcut={goToShortcut}
                            onStep={step}
                            onViewChange={goToView}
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
                className="gap-5"
            >
                <div
                    role="toolbar"
                    className="flex flex-wrap items-center justify-between gap-3"
                >
                    <TabsList
                        aria-label="Activity filter"
                        className="h-auto! gap-1 overflow-visible rounded-none border-0 bg-transparent p-0 dark:bg-transparent"
                    >
                        <TabsTrigger value="all" className={FILTER_TAB_CLASSES}>
                            All
                            <span className={FILTER_COUNT_CLASSES}>
                                {filterCounts.all}
                            </span>
                        </TabsTrigger>
                        <TabsTrigger
                            value="low_activity"
                            className={FILTER_TAB_CLASSES}
                        >
                            Low activity
                            <span className={FILTER_COUNT_CLASSES}>
                                {filterCounts.lowActivity}
                            </span>
                        </TabsTrigger>
                    </TabsList>
                    <ZoomControl
                        level={zoomLevel}
                        onLevelChange={setZoomLevel}
                    />
                </div>

                {showSelectionRow && (
                    <div
                        role="toolbar"
                        className="flex min-h-8 items-center gap-3"
                    >
                        <div className="flex items-center gap-2">
                            <Checkbox
                                id="select-all-captures"
                                className="size-5 rounded-[6px] border-input [&_svg]:size-3.5"
                                checked={allCapturesChecked}
                                onCheckedChange={(checked) =>
                                    toggleCaptures(
                                        allCaptureIds,
                                        checked !== false,
                                    )
                                }
                            />
                            <label
                                htmlFor="select-all-captures"
                                className="text-sm/5 font-medium whitespace-nowrap text-foreground"
                            >
                                Select all
                            </label>
                        </div>

                        {selectedGroups.length > 0 && (
                            <>
                                <span className="text-[13px]/[18px] font-medium whitespace-nowrap text-muted-foreground tabular-nums">
                                    {selectedGroups.length} selected
                                </span>
                                <DeleteCapturesDialog
                                    {...deleteContext}
                                    captureIds={visibleSelectedIds}
                                    count={selectedGroups.length}
                                    groups={selectedGroups}
                                    trigger={
                                        <Button
                                            variant="ghost"
                                            size="sm"
                                            className={
                                                DANGER_TRIGGER_CLASS_NAME
                                            }
                                        >
                                            <Trash2 />
                                            Delete
                                        </Button>
                                    }
                                />
                            </>
                        )}
                    </div>
                )}

                <div className="my-1 h-px bg-divider" aria-hidden="true" />

                <TabsContent value="all">{capturesPanel}</TabsContent>
                <TabsContent value="low_activity">{capturesPanel}</TabsContent>
            </Tabs>

            <ScreencastViewer
                groups={captureGroups}
                openIndex={viewerIndex}
                timezone={timezone}
                onIndexChange={setViewerIndex}
                actions={
                    canDeleteForViewedMember &&
                    openGroup !== undefined && (
                        <DeleteCapturesDialog
                            {...deleteContext}
                            captureIds={openGroup.captures.map(
                                (capture) => capture.id,
                            )}
                            count={1}
                            groups={[openGroup]}
                            trigger={
                                <Button
                                    variant="outline-neutral"
                                    size="sm"
                                    className={cn(
                                        DANGER_TRIGGER_CLASS_NAME,
                                        'border-destructive/50 hover:border-destructive',
                                    )}
                                >
                                    <Trash2 />
                                    Delete
                                </Button>
                            }
                        />
                    )
                }
                activity={(group) => (
                    <div className="grid grid-cols-1 gap-3 sm:grid-cols-2">
                        <ActivityBar
                            kind="keyboard"
                            count={group.captures[0].keystrokes}
                            peak={peakFor(group.capturedAt)?.keystrokes ?? null}
                            durationSeconds={group.captures[0].durationSeconds}
                            showLabel
                        />
                        <ActivityBar
                            kind="mouse"
                            count={group.captures[0].mouseMovements}
                            peak={
                                peakFor(group.capturedAt)?.mouseMovements ??
                                null
                            }
                            durationSeconds={group.captures[0].durationSeconds}
                            showLabel
                        />
                    </div>
                )}
            />
        </div>
    );
}
