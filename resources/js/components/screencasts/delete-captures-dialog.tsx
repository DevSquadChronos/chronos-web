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

export function removedSecondsFor(groups: CaptureGroup[]): number {
    const entries = new Map<
        number,
        { trackedSeconds: number; moments: Map<string, number> }
    >();

    for (const capture of groups.flatMap((group) => group.captures)) {
        const entry = entries.get(capture.timeEntryId) ?? {
            trackedSeconds: capture.timeEntryTrackedSeconds,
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

    return Array.from(entries.values()).reduce(
        (total, entry) =>
            total +
            Math.min(
                entry.trackedSeconds,
                Array.from(entry.moments.values()).reduce(
                    (sum, seconds) => sum + seconds,
                    0,
                ),
            ),
        0,
    );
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
        removedSeconds: number;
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
    removedSeconds,
    trigger,
}: Props) {
    const { delete: destroyCaptures, processing, transform } = useForm({});
    const single = count === 1;
    const interval = formatDashboardDuration(
        count > 0 ? removedSeconds / count : 0,
    );
    const after = Math.max(0, trackedSeconds - removedSeconds);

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
                        Each screencast stands for {interval} of tracked time.
                        Deleting {single ? 'it' : 'them'} also removes{' '}
                        {formatDashboardDuration(removedSeconds)} from{' '}
                        {memberName}&apos;s total for {periodLabel}:{' '}
                        {formatDashboardDuration(trackedSeconds)} becomes{' '}
                        {formatDashboardDuration(after)}.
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
