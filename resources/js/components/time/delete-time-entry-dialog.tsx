import { useState } from 'react';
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
import { Input } from '@/components/ui/input';
import { Label } from '@/components/ui/label';
import { formatClock } from '@/lib/time-entries';
import type { TimeEntryRow } from '@/types/time-entries';

type Props = {
    readonly entry: TimeEntryRow | null;
    readonly timezone: string;
    readonly forOtherMember: boolean;
    readonly processing: boolean;
    readonly onCancel: () => void;
    readonly onConfirm: (entry: TimeEntryRow, reason: string) => void;
};

export default function DeleteTimeEntryDialog({
    entry,
    timezone,
    forOtherMember,
    processing,
    onCancel,
    onConfirm,
}: Props) {
    const [reason, setReason] = useState('');

    const open = entry !== null;

    return (
        <AlertDialog
            open={open}
            onOpenChange={(next) => {
                if (!next) {
                    setReason('');
                    onCancel();
                }
            }}
        >
            <AlertDialogContent>
                <AlertDialogHeader>
                    <AlertDialogTitle>Remove this entry?</AlertDialogTitle>
                    <AlertDialogDescription>
                        {entry !== null && (
                            <>
                                The {formatClock(entry.startedAt, timezone)}–
                                {formatClock(entry.endedAt, timezone)} entry on{' '}
                                {entry.project?.name ?? 'PTO'} stops counting
                                towards{' '}
                                {forOtherMember ? "this member's" : 'your'}{' '}
                                tracked time. Its screenshots are kept.
                            </>
                        )}
                    </AlertDialogDescription>
                </AlertDialogHeader>

                <div className="flex flex-col gap-2">
                    <Label htmlFor="delete-entry-reason">
                        Reason (required)
                    </Label>
                    <Input
                        id="delete-entry-reason"
                        maxLength={500}
                        value={reason}
                        onChange={(event) => setReason(event.target.value)}
                        placeholder="Why is this entry wrong?"
                    />
                </div>

                <AlertDialogFooter>
                    <AlertDialogCancel>Keep it</AlertDialogCancel>
                    <AlertDialogAction
                        variant="danger"
                        disabled={processing || reason.trim() === ''}
                        onClick={(event) => {
                            event.preventDefault();

                            if (entry !== null) {
                                onConfirm(entry, reason);
                            }
                        }}
                    >
                        Remove entry
                    </AlertDialogAction>
                </AlertDialogFooter>
            </AlertDialogContent>
        </AlertDialog>
    );
}
