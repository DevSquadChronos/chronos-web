import {
    AlertDialog,
    AlertDialogAction,
    AlertDialogCancel,
    AlertDialogContent,
    AlertDialogDescription,
    AlertDialogFooter,
    AlertDialogHeader,
    AlertDialogTitle,
} from '@/components/ui/alert-dialog';
import { EDIT_TIME_FORMAT, formatTime } from '@/lib/time-entries';
import type { TimelineBand } from '@/types/time-entries';

type Props = {
    readonly conflicts: readonly TimelineBand[];
    readonly timezone: string;
    readonly processing: boolean;
    readonly onCancel: () => void;
    readonly onConfirm: () => void;
};

export default function OverwriteTimeDialog({
    conflicts,
    timezone,
    processing,
    onCancel,
    onConfirm,
}: Props) {
    return (
        <AlertDialog
            open={conflicts.length > 0}
            onOpenChange={(next) => {
                if (!next) {
                    onCancel();
                }
            }}
        >
            <AlertDialogContent>
                <AlertDialogHeader>
                    <AlertDialogTitle>
                        Overwrite existing time?
                    </AlertDialogTitle>
                    <AlertDialogDescription>
                        This interval overlaps the time below. Saving replaces
                        the overlapping part, and it cannot be restored.
                    </AlertDialogDescription>
                </AlertDialogHeader>

                <ul className="flex flex-col gap-1 text-sm text-foreground">
                    {conflicts.map((band) => (
                        <li key={band.id} className="tabular-nums">
                            {formatTime(
                                band.startedAt,
                                timezone,
                                EDIT_TIME_FORMAT,
                            )}{' '}
                            –{' '}
                            {formatTime(
                                band.endedAt,
                                timezone,
                                EDIT_TIME_FORMAT,
                            )}{' '}
                            <span className="text-muted-foreground">
                                ({band.label})
                            </span>
                        </li>
                    ))}
                </ul>

                <AlertDialogFooter>
                    <AlertDialogCancel>Keep editing</AlertDialogCancel>
                    <AlertDialogAction
                        variant="danger"
                        disabled={processing}
                        onClick={(event) => {
                            event.preventDefault();
                            onConfirm();
                        }}
                    >
                        Overwrite
                    </AlertDialogAction>
                </AlertDialogFooter>
            </AlertDialogContent>
        </AlertDialog>
    );
}
