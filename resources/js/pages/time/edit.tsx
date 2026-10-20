import { Head, router, usePage } from '@inertiajs/react';
import { ChevronLeftIcon, ChevronRightIcon } from 'lucide-react';
import { SectionCardHeader } from '@/components/dashboard/section-card';
import TimelineBar from '@/components/dashboard/user/timeline-bar';
import DatePicker from '@/components/time/date-picker';
import MemberSelect from '@/components/time/member-select';
import TimeEntriesTable from '@/components/time/time-entries-table';
import TimezoneSelect from '@/components/time/timezone-select';
import { Card } from '@/components/ui/card';
import { useAutoSaveTimezone } from '@/hooks/use-auto-save-timezone';
import { SECTION_CARD_CLASSES } from '@/lib/dashboard';
import { EDIT_TIME_FORMAT, shiftDate, todayIn } from '@/lib/time-entries';
import { cn } from '@/lib/utils';
import dayRoute from '@/routes/time/day';
import type { Organization } from '@/types';
import type { EditTimePageProps } from '@/types/time-entries';

type PageProps = {
    organizations: Organization[];
    currentOrganizationId: number | null;
};

const STEPPER_BUTTON_CLASSES =
    'flex h-10 w-10 items-center justify-center text-muted-foreground transition-colors hover:bg-accent hover:text-foreground focus-visible:ring-2 focus-visible:ring-ring focus-visible:outline-none focus-visible:ring-inset disabled:cursor-not-allowed disabled:opacity-40 disabled:hover:bg-transparent';

function plural(count: number, word: string): string {
    return `${count} ${word}${count === 1 ? '' : 's'}`;
}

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

    useAutoSaveTimezone(
        organization?.slug ?? '',
        hasStoredTimezone || !viewingSelf,
    );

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

    const adjustedCount = timeline.filter(
        (band) => band.isManuallyAdjusted,
    ).length;

    const intervalsSubtitle = [
        plural(timeline.length, 'interval'),
        `${adjustedCount} adjusted`,
        ...(EDIT_TIME_FORMAT === '24h' ? ['times in 24h'] : []),
    ].join(' · ');

    return (
        <>
            <Head title="Edit time" />

            <div className="flex flex-col gap-5 pt-7 pr-8 pb-7 pl-5 font-sans">
                <header className="flex min-w-0 flex-col gap-1">
                    <h1 className="text-3xl/9 font-extrabold tracking-[-0.025em] text-foreground">
                        Edit time
                    </h1>
                    <p className="text-sm/5 font-medium text-muted-foreground">
                        {!viewingSelf && selectedMember !== undefined
                            ? `Viewing ${selectedMember.name}'s day.`
                            : 'Review and correct your tracked day.'}
                    </p>
                </header>

                <div
                    role="toolbar"
                    aria-label="Day controls"
                    className="flex flex-wrap items-center gap-3"
                >
                    {members !== null && (
                        <MemberSelect
                            members={members}
                            selectedMemberId={selectedMemberId}
                            viewingSelf={viewingSelf}
                            onSelect={goToMember}
                        />
                    )}

                    <div className="ms-auto flex min-w-0 flex-wrap items-center gap-3">
                        <TimezoneSelect
                            organization={organization.slug}
                            timezone={timezone}
                            readOnly={!viewingSelf}
                            className="h-10 w-[220px] max-w-full gap-3 rounded-full border-input bg-card pr-3 pl-4 font-medium text-foreground [&>span>svg]:hidden"
                        />

                        <div className="flex items-center overflow-hidden rounded-full border border-input bg-card">
                            <button
                                type="button"
                                onClick={() => goToDay(shiftDate(date, -1))}
                                aria-label="Go to the previous day"
                                className={STEPPER_BUTTON_CLASSES}
                            >
                                <ChevronLeftIcon className="size-5" />
                            </button>

                            <span
                                aria-hidden="true"
                                className="h-6 w-px bg-border"
                            />

                            <DatePicker
                                date={date}
                                timezone={timezone}
                                onSelect={goToDay}
                            />

                            <span
                                aria-hidden="true"
                                className="h-6 w-px bg-border"
                            />

                            <button
                                type="button"
                                onClick={() => goToDay(shiftDate(date, 1))}
                                disabled={isToday}
                                aria-label="Go to the next day"
                                className={STEPPER_BUTTON_CLASSES}
                            >
                                <ChevronRightIcon className="size-5" />
                            </button>
                        </div>
                    </div>
                </div>

                <Card className={SECTION_CARD_CLASSES}>
                    <TimelineBar
                        day={{
                            date,
                            startedAt: summary.startedAt,
                            finishedAt: summary.finishedAt,
                            trackedSeconds: summary.trackedSeconds,
                            bands: timeline,
                        }}
                        timezone={timezone}
                        timeFormat={EDIT_TIME_FORMAT}
                    />
                </Card>

                <Card className={cn(SECTION_CARD_CLASSES, 'min-w-0')}>
                    <SectionCardHeader
                        title="Intervals"
                        subtitle={intervalsSubtitle}
                    />

                    <TimeEntriesTable
                        entries={entries}
                        notWorking={notWorking}
                        timeline={timeline}
                        summary={summary}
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
                </Card>
            </div>
        </>
    );
}

EditTime.layout = { fullWidth: true, scene: true };

const SHORTCUTS = [
    { keys: '↑ ↓', action: 'Move between entries' },
    { keys: 'E', action: 'Edit the focused entry' },
    { keys: 'Enter', action: 'Save the entry being edited' },
    { keys: 'Esc', action: 'Discard the edit' },
];

function ShortcutLegend() {
    return (
        <div className="flex flex-wrap items-center gap-x-5 gap-y-2 pt-5 text-xs text-muted-foreground">
            <span className="font-semibold">Keyboard</span>
            {SHORTCUTS.map((shortcut) => (
                <span
                    key={shortcut.action}
                    className="flex items-center gap-1.5"
                >
                    <kbd className="rounded border border-border bg-muted px-1.5 py-0.5 font-mono text-[11px] text-foreground">
                        {shortcut.keys}
                    </kbd>
                    {shortcut.action}
                </span>
            ))}
        </div>
    );
}
