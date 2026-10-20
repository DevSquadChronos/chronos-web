import { Head, router, usePage } from '@inertiajs/react';
import { ChevronLeftIcon, ChevronRightIcon } from 'lucide-react';
import { useEffect } from 'react';
import DatePicker from '@/components/time/date-picker';
import DayTimeline from '@/components/time/day-timeline';
import MemberSelect from '@/components/time/member-select';
import TimeEntriesTable from '@/components/time/time-entries-table';
import TimezoneSelect from '@/components/time/timezone-select';
import {
    formatClock,
    formatDuration,
    shiftDate,
    todayIn,
} from '@/lib/time-entries';
import { resolveBrowserTimezone } from '@/lib/timezones';
import dayRoute from '@/routes/time/day';
import timezoneRoute from '@/routes/time/timezone';
import type { Organization } from '@/types';
import type { EditTimePageProps } from '@/types/time-entries';

type PageProps = {
    organizations: Organization[];
    currentOrganizationId: number | null;
};

export default function EditTime({
    date,
    timezone,
    highlightedEntryId,
    summary,
    entries,
    notWorking,
    timeline,
    projects,
    hasStoredTimezone,
    members,
    selectedMemberId,
    viewerId,
    viewingSelf,
    canEdit,
    readOnlyReason,
}: Readonly<EditTimePageProps>) {
    const { organizations, currentOrganizationId } = usePage<PageProps>().props;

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

    if (organization === undefined) {
        return null;
    }

    const goToDay = (nextDate: string) => {
        router.put(
            dayRoute.update.url({ organization: organization.slug }),
            viewingSelf
                ? { date: nextDate }
                : { date: nextDate, member: selectedMemberId },
            { preserveScroll: true },
        );
    };

    const goToMember = (memberId: number | null) => {
        router.get(
            globalThis.location.pathname,
            { member: memberId ?? viewerId },
            { preserveScroll: true, preserveState: false },
        );
    };

    const selectedMember = members
        ? [...members.active, ...members.deactivated].find(
              (candidate) => candidate.id === selectedMemberId,
          )
        : undefined;

    const isToday = date >= todayIn(timezone);

    return (
        <>
            <Head title="Edit Time" />

            <div className="flex flex-col gap-3 @min-[768px]:flex-row @min-[768px]:items-center @min-[768px]:justify-between">
                <div className="flex flex-col gap-1">
                    <h1 className="text-2xl font-bold">Edit Time</h1>

                    {!viewingSelf && selectedMember !== undefined && (
                        <p className="text-sm text-slate-500 dark:text-slate-400">
                            Viewing{' '}
                            <span className="font-medium text-slate-900 dark:text-slate-100">
                                {selectedMember.name}
                            </span>
                        </p>
                    )}
                </div>

                <div className="flex flex-wrap items-center gap-2">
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

                    <button
                        type="button"
                        onClick={() => goToDay(shiftDate(date, -1))}
                        aria-label="Go to the previous day"
                        className="rounded-md p-1 text-slate-500 transition-colors hover:bg-slate-100 hover:text-slate-900 dark:text-slate-400 dark:hover:bg-slate-800 dark:hover:text-slate-100"
                    >
                        <ChevronLeftIcon className="size-6" />
                    </button>

                    <DatePicker
                        date={date}
                        timezone={timezone}
                        onSelect={goToDay}
                    />

                    <button
                        type="button"
                        onClick={() => goToDay(shiftDate(date, 1))}
                        disabled={isToday}
                        aria-label="Go to the next day"
                        className="rounded-md p-1 text-slate-500 transition-colors hover:bg-slate-100 hover:text-slate-900 disabled:cursor-not-allowed disabled:opacity-40 dark:text-slate-400 dark:hover:bg-slate-800 dark:hover:text-slate-100"
                    >
                        <ChevronRightIcon className="size-6" />
                    </button>
                </div>
            </div>

            <div className="rounded-xl border border-slate-200 bg-white p-5 dark:border-slate-700 dark:bg-slate-900">
                <div className="flex flex-col gap-3 @min-[768px]:flex-row @min-[768px]:items-center @min-[768px]:justify-between">
                    <Stat
                        label="Worked"
                        value={formatDuration(summary.trackedSeconds)}
                    />
                    <Stat
                        label="Started"
                        value={formatClock(summary.startedAt, timezone)}
                    />
                    <Stat
                        label="Finished"
                        value={formatClock(summary.finishedAt, timezone)}
                    />
                </div>

                <DayTimeline
                    entries={timeline}
                    date={date}
                    timezone={timezone}
                />

                <TimeEntriesTable
                    entries={entries}
                    notWorking={notWorking}
                    timeline={timeline}
                    projects={projects}
                    organization={organization.slug}
                    date={date}
                    timezone={timezone}
                    highlightedEntryId={highlightedEntryId}
                    canEdit={canEdit}
                    readOnlyReason={readOnlyReason}
                    memberId={viewingSelf ? null : selectedMemberId}
                />

                {canEdit && <ShortcutLegend />}
            </div>
        </>
    );
}

const SHORTCUTS = [
    { keys: '\u2191 \u2193', action: 'Move between entries' },
    { keys: 'E', action: 'Edit the focused entry' },
    { keys: 'Enter', action: 'Save the entry being edited' },
    { keys: 'Esc', action: 'Discard the edit' },
];

function ShortcutLegend() {
    return (
        <div className="flex flex-wrap items-center gap-x-5 gap-y-2 pt-5 text-xs text-slate-500 dark:text-slate-400">
            <span className="font-medium">Keyboard</span>
            {SHORTCUTS.map((shortcut) => (
                <span
                    key={shortcut.action}
                    className="flex items-center gap-1.5"
                >
                    <kbd className="rounded border border-slate-300 bg-slate-50 px-1.5 py-0.5 font-mono text-[11px] text-slate-600 dark:border-slate-600 dark:bg-slate-800 dark:text-slate-300">
                        {shortcut.keys}
                    </kbd>
                    {shortcut.action}
                </span>
            ))}
        </div>
    );
}

function Stat({
    label,
    value,
}: {
    readonly label: string;
    readonly value: string;
}) {
    return (
        <span className="flex items-center gap-2 text-lg">
            <span className="text-slate-400 dark:text-slate-500">{label}:</span>
            <span className="font-medium text-slate-900 dark:text-slate-100">
                {value}
            </span>
        </span>
    );
}
