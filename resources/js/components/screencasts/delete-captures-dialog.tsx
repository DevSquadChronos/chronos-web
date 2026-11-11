import { useForm } from '@inertiajs/react';
import type { ReactNode } from 'react';
import {
    AlertDialog,
    AlertDialogAction,
    AlertDialogCancel,
    AlertDialogContent,
    AlertDialogDescription,
    AlertDialogFooter,
    AlertDialogHeader,
    AlertDialogTitle,
    AlertDialogTrigger,
} from '@/components/ui/alert-dialog';
import { Spinner } from '@/components/ui/spinner';
import { formatDashboardDuration } from '@/lib/dashboard';
import { destroy } from '@/routes/screencasts';
import type {
    CaptureGroup,
    ScreencastsDeletedFlash,
} from '@/types/screencasts';

export const DANGER_TRIGGER_CLASS_NAME =
    'h-8 gap-1.5 px-3 py-0 text-sm font-medium text-destructive hover:bg-destructive/10 hover:text-destructive [&_svg:not([class*=size-])]:size-4';

type DeletionImpact = {
    intervalSeconds: number | null;
    removedSeconds: number;
    earlierDaySeconds: number;
    runningSeconds: number;
};

function deletionImpactFor(groups: CaptureGroup[]): DeletionImpact {
    const entries = new Map<
        number,
        {
            trackedSeconds: number;
            running: boolean;
            inPeriod: boolean;
            moments: Map<string, number>;
        }
    >();

    for (const capture of groups.flatMap((group) => group.captures)) {
        const entry = entries.get(capture.timeEntryId) ?? {
            trackedSeconds: capture.timeEntryTrackedSeconds,
            running: capture.timeEntryRunning,
            inPeriod: capture.timeEntryInPeriod,
            moments: new Map<string, number>(),
        };

        entry.moments.set(
            capture.capturedAt,
            Math.max(
                entry.moments.get(capture.capturedAt) ?? 0,
                capture.durationSeconds,
            ),
        );
        entries.set(capture.timeEntryId, entry);
    }

    const intervals = new Set<number>();
    let removedSeconds = 0;
    let earlierDaySeconds = 0;
    let runningSeconds = 0;

    for (const entry of entries.values()) {
        const seconds = Array.from(entry.moments.values()).reduce(
            (sum, momentSeconds) => {
                intervals.add(momentSeconds);

                return sum + momentSeconds;
            },
            0,
        );

        const cappedSeconds = Math.min(entry.trackedSeconds, seconds);

        if (entry.running) {
            runningSeconds += seconds;
        } else if (entry.inPeriod) {
            removedSeconds += cappedSeconds;
        } else {
            earlierDaySeconds += cappedSeconds;
        }
    }

    return {
        intervalSeconds: intervals.size === 1 ? [...intervals][0] : null,
        removedSeconds,
        earlierDaySeconds,
        runningSeconds,
    };
}

export type DeleteContext = {
    organization: string;
    memberId: number;
    memberName: string;
    periodLabel: string;
    trackedSeconds: number;
    reloadOnly: string[];
    onDeleted: (
        flash: ScreencastsDeletedFlash,
        trackedSecondsAfter: number,
    ) => void;
};

type Props = Readonly<
    DeleteContext & {
        captureIds: number[];
        count: number;
        groups: CaptureGroup[];
        trigger: ReactNode;
    }
>;

export default function DeleteCapturesDialog({
    organization,
    memberId,
    memberName,
    periodLabel,
    trackedSeconds,
    reloadOnly,
    onDeleted,
    captureIds,
    count,
    groups,
    trigger,
}: Props) {
    const { delete: destroyCaptures, processing, transform } = useForm({});
    const single = count === 1;
    const {
        intervalSeconds,
        removedSeconds,
        earlierDaySeconds,
        runningSeconds,
    } = deletionImpactFor(groups);
    const after = Math.max(0, trackedSeconds - removedSeconds);
    const them = single ? 'it' : 'them';
    const total = `${memberName}'s total for ${periodLabel}`;
    const sentences = [
        intervalSeconds !== null &&
            `Each screencast stands for ${formatDashboardDuration(intervalSeconds)} of tracked time.`,
        removedSeconds > 0 || (earlierDaySeconds === 0 && runningSeconds === 0)
            ? `Deleting ${them} also removes ${formatDashboardDuration(removedSeconds)} from ${total}: ${formatDashboardDuration(trackedSeconds)} becomes ${formatDashboardDuration(after)}.`
            : `${total} stays ${formatDashboardDuration(trackedSeconds)}.`,
        earlierDaySeconds > 0 &&
            `${formatDashboardDuration(earlierDaySeconds)} comes off the earlier day ${single ? 'its' : 'their'} time entry started on.`,
        runningSeconds > 0 &&
            `${formatDashboardDuration(runningSeconds)} comes off the running timer when it stops.`,
    ].filter(Boolean);

    function submit() {
        transform(() => ({ ids: captureIds, member: memberId }));
        destroyCaptures(destroy.url({ organization }), {
            preserveScroll: true,
            only: reloadOnly,
            onSuccess: (page) => {
                const flash = page.flash.screencastsDeleted as
                    | ScreencastsDeletedFlash
                    | undefined;

                if (flash) {
                    onDeleted(flash, Number(page.props.trackedSeconds));
                }
            },
        });
    }

    return (
        <AlertDialog>
            <AlertDialogTrigger asChild>{trigger}</AlertDialogTrigger>

            <AlertDialogContent>
                <AlertDialogHeader>
                    <AlertDialogTitle>
                        {single
                            ? 'Delete this screencast?'
                            : `Delete ${count} screencasts?`}
                    </AlertDialogTitle>
                    <AlertDialogDescription>
                        {sentences.join(' ')}
                    </AlertDialogDescription>
                </AlertDialogHeader>

                <AlertDialogFooter>
                    <AlertDialogCancel>Cancel</AlertDialogCancel>
                    <AlertDialogAction
                        variant="danger"
                        disabled={processing}
                        onClick={(event) => {
                            event.preventDefault();
                            submit();
                        }}
                    >
                        {processing && <Spinner />}
                        {single
                            ? 'Delete screencast'
                            : `Delete ${count} screencasts`}
                    </AlertDialogAction>
                </AlertDialogFooter>
            </AlertDialogContent>
        </AlertDialog>
    );
}
