import { useForm } from '@inertiajs/react';
import type { ReactNode } from 'react';
import { useTranslation } from 'react-i18next';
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
import { useFormat } from '@/lib/format';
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
    const { t } = useTranslation();
    const { duration } = useFormat();
    const { delete: destroyCaptures, processing, transform } = useForm({});
    const single = count === 1;
    const {
        intervalSeconds,
        removedSeconds,
        earlierDaySeconds,
        runningSeconds,
    } = deletionImpactFor(groups);
    const after = Math.max(0, trackedSeconds - removedSeconds);
    const removesKey = single
        ? "Deleting it also removes {{removed}} from {{member}}'s total for {{period}}: {{tracked}} becomes {{after}}."
        : "Deleting them also removes {{removed}} from {{member}}'s total for {{period}}: {{tracked}} becomes {{after}}.";
    const sentences = [
        intervalSeconds !== null &&
            t('Each screencast stands for {{duration}} of tracked time.', {
                duration: duration(intervalSeconds),
            }),
        removedSeconds > 0 || (earlierDaySeconds === 0 && runningSeconds === 0)
            ? t(removesKey, {
                  removed: duration(removedSeconds),
                  member: memberName,
                  period: periodLabel,
                  tracked: duration(trackedSeconds),
                  after: duration(after),
              })
            : t("{{member}}'s total for {{period}} stays {{tracked}}.", {
                  member: memberName,
                  period: periodLabel,
                  tracked: duration(trackedSeconds),
              }),
        earlierDaySeconds > 0 &&
            t(
                single
                    ? '{{duration}} comes off the earlier day its time entry started on.'
                    : '{{duration}} comes off the earlier day their time entry started on.',
                { duration: duration(earlierDaySeconds) },
            ),
        runningSeconds > 0 &&
            t('{{duration}} comes off the running timer when it stops.', {
                duration: duration(runningSeconds),
            }),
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
                        {t('Delete {{count}} screencasts?', { count })}
                    </AlertDialogTitle>
                    <AlertDialogDescription>
                        {sentences.join(' ')}
                    </AlertDialogDescription>
                </AlertDialogHeader>

                <AlertDialogFooter>
                    <AlertDialogCancel>{t('Cancel')}</AlertDialogCancel>
                    <AlertDialogAction
                        variant="danger"
                        disabled={processing}
                        onClick={(event) => {
                            event.preventDefault();
                            submit();
                        }}
                    >
                        {processing && <Spinner />}
                        {t('Delete {{count}} screencasts', { count })}
                    </AlertDialogAction>
                </AlertDialogFooter>
            </AlertDialogContent>
        </AlertDialog>
    );
}
