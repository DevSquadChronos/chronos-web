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
    runningSeconds: number;
};

function deletionImpactFor(groups: CaptureGroup[]): DeletionImpact {
    const entries = new Map<
        number,
        {
            trackedSeconds: number;
            running: boolean;
            moments: Map<string, number>;
        }
    >();

    for (const capture of groups.flatMap((group) => group.captures)) {
        const entry = entries.get(capture.timeEntryId) ?? {
            trackedSeconds: capture.timeEntryTrackedSeconds,
            running: capture.timeEntryRunning,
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
    let runningSeconds = 0;

    for (const entry of entries.values()) {
        const seconds = Array.from(entry.moments.values()).reduce(
            (sum, momentSeconds) => {
                intervals.add(momentSeconds);

                return sum + momentSeconds;
            },
            0,
        );

        if (entry.running) {
            runningSeconds += seconds;
        } else {
            removedSeconds += Math.min(entry.trackedSeconds, seconds);
        }
    }

    return {
        intervalSeconds: intervals.size === 1 ? [...intervals][0] : null,
        removedSeconds,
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
    onDeleted: (flash: ScreencastsDeletedFlash) => void;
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
    const { intervalSeconds, removedSeconds, runningSeconds } =
        deletionImpactFor(groups);
    const after = Math.max(0, trackedSeconds - removedSeconds);
    const them = single ? 'it' : 'them';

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
                    onDeleted(flash);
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
                        {intervalSeconds !== null &&
                            `Each screencast stands for ${formatDashboardDuration(intervalSeconds)} of tracked time. `}
                        {(removedSeconds > 0 || runningSeconds === 0) &&
                            `Deleting ${them} also removes ${formatDashboardDuration(removedSeconds)} from ${memberName}'s total for ${periodLabel}: ${formatDashboardDuration(trackedSeconds)} becomes ${formatDashboardDuration(after)}. `}
                        {runningSeconds > 0 &&
                            (removedSeconds > 0
                                ? `Another ${formatDashboardDuration(runningSeconds)} comes off the running timer when it stops.`
                                : `Deleting ${them} takes ${formatDashboardDuration(runningSeconds)} off the running timer when it stops; ${memberName}'s total for ${periodLabel} stays ${formatDashboardDuration(trackedSeconds)} until then.`)}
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
