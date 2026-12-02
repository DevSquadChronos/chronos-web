import { Head, router, usePage } from '@inertiajs/react';
import { ChevronLeftIcon, ChevronRightIcon } from 'lucide-react';
import { useState } from 'react';
import TimelineBar from '@/components/dashboard/user/timeline-bar';
import PageHeader from '@/components/page-header';
import DatePicker from '@/components/time/date-picker';
import MemberSelect from '@/components/time/member-select';
import TimeEntriesTable from '@/components/time/time-entries-table';
import type { EditRequest } from '@/components/time/time-entries-table';
import TimezoneSelect from '@/components/time/timezone-select';
import { Card } from '@/components/ui/card';
import { useAutoSaveTimezone } from '@/hooks/use-auto-save-timezone';
import { SECTION_CARD_CLASSES } from '@/lib/dashboard';
import { EDIT_TIME_FORMAT, shiftDate, todayIn } from '@/lib/time-entries';
import { edit as editRoute } from '@/routes/time';
import dayRoute from '@/routes/time/day';
import type { Organization } from '@/types';
import type { EditTimePageProps } from '@/types/time-entries';

type PageProps = {
    organizations: Organization[];
    currentOrganizationId: number | null;
};

const STEPPER_BUTTON_CLASSES =
    'flex size-8 items-center justify-center rounded-full text-muted-foreground transition-colors hover:bg-accent hover:text-foreground focus-visible:ring-2 focus-visible:ring-ring focus-visible:outline-none disabled:cursor-not-allowed disabled:opacity-40 disabled:hover:bg-transparent';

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
    carriedOver,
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
    const [hoveredEntryId, setHoveredEntryId] = useState<number | null>(null);
    const [editRequest, setEditRequest] = useState<EditRequest | null>(null);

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

    const requestEdit = (entryId: number) => {
        setEditRequest((previous) => ({
            entryId,
            nonce: (previous?.nonce ?? 0) + 1,
        }));
    };

    const editFromTimeline = (entryId: number) => {
        if (
            timeline.some((band) => band.id === entryId && band.isPto) ||
            (carriedOver?.id === entryId && carriedOver.isPto)
        ) {
            return;
        }

        if (entries.data.some((entry) => entry.id === entryId)) {
            requestEdit(entryId);

            return;
        }

        router.get(
            editRoute.url(
                { organization: organization.slug },
                {
                    query: viewingSelf
                        ? { entry: entryId }
                        : { entry: entryId, member: selectedMemberId },
                },
            ),
            {},
            {
                preserveScroll: true,
                preserveState: true,
                onSuccess: () => requestEdit(entryId),
            },
        );
    };

    const selectedMember = members
        ? [...members.active, ...members.deactivated].find(
              (candidate) => candidate.id === selectedMemberId,
          )
        : undefined;

    const isToday = date >= todayIn(timezone);

    const adjustedCount = timeline.filter(
        (band) => band.isManuallyAdjusted && !band.isPto,
    ).length;

    const intervalsSubtitle = [
        plural(timeline.length, 'interval'),
        ...(adjustedCount > 0 ? [`${adjustedCount} adjusted`] : []),
        ...(EDIT_TIME_FORMAT === '24h' ? ['times in 24h'] : []),
    ].join(' · ');

    return (
        <>
            <Head title="Edit time" />

            <div className="flex flex-col gap-4">
                <PageHeader
                    title="Edit time"
                    description={
                        !viewingSelf && selectedMember !== undefined
                            ? `Viewing ${selectedMember.name}'s day. Edited rows are marked as adjusted.`
                            : 'Review the day, then fix or add intervals. Edited rows are marked as adjusted.'
                    }
                />

                <div
                    role="toolbar"
                    aria-label="Day controls"
                    className="flex flex-wrap items-center gap-3"
                >
                    <div className="flex min-w-0 flex-wrap items-center gap-3">
                        <button
                            type="button"
                            onClick={() => goToDay(shiftDate(date, -1))}
                            aria-label="Previous day"
                            className={STEPPER_BUTTON_CLASSES}
                        >
                            <ChevronLeftIcon className="size-4" />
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
                            aria-label="Next day"
                            className={STEPPER_BUTTON_CLASSES}
                        >
                            <ChevronRightIcon className="size-4" />
                        </button>
                    </div>

                    <div className="ms-auto flex min-w-0 flex-wrap items-center gap-3">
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
                            className="h-10 w-[220px] max-w-full gap-3 rounded-full border-input bg-card pr-3 pl-4 font-medium text-foreground [&>span>svg]:hidden"
                        />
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
                        carriedOver={carriedOver}
                        onSegmentHover={setHoveredEntryId}
                        onSegmentSelect={canEdit ? editFromTimeline : undefined}
                        fullDay
                    />
                </Card>

                <section
                    aria-labelledby="intervals-heading"
                    className="flex min-w-0 flex-col gap-3"
                >
                    <div>
                        <h2
                            id="intervals-heading"
                            className="mb-0.5 text-xl/tight font-extrabold tracking-[-0.02em] text-foreground"
                        >
                            Intervals
                        </h2>
                        <p className="text-sm text-body">{intervalsSubtitle}</p>
                    </div>

                    <TimeEntriesTable
                        entries={entries}
                        notWorking={notWorking}
                        carriedOver={carriedOver}
                        timeline={timeline}
                        summary={summary}
                        projects={projects}
                        organization={organization.slug}
                        date={date}
                        timezone={timezone}
                        highlightedEntryId={highlightedEntryId}
                        hoveredEntryId={hoveredEntryId}
                        editRequest={editRequest}
                        canEdit={canEdit}
                        readOnlyReason={readOnlyReason}
                        memberId={viewingSelf ? null : selectedMemberId}
                    />

                    {canEdit && <ShortcutLegend />}
                </section>
            </div>
        </>
    );
}

EditTime.layout = { scene: true };

const SHORTCUTS = [
    { keys: '↑ ↓', action: 'Move between entries' },
    { keys: 'E', action: 'Edit the focused entry' },
    { keys: 'Enter', action: 'Save the entry being edited' },
    { keys: 'Esc', action: 'Discard the edit' },
];

function ShortcutLegend() {
    return (
        <div className="flex flex-wrap items-center gap-x-5 gap-y-2 pt-2 text-xs text-muted-foreground">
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
