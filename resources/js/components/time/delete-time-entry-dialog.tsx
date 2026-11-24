import { useState } from 'react';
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
} from '@/components/ui/alert-dialog';
import { Input } from '@/components/ui/input';
import { Label } from '@/components/ui/label';
import { useFormat } from '@/lib/format';
import { formatTime, timeFormatFor } from '@/lib/time-entries';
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
    const { t } = useTranslation();
    const { locale } = useFormat();
    const timeFormat = timeFormatFor(locale);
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
                    <AlertDialogTitle>
                        {t('time.delete.title')}
                    </AlertDialogTitle>
                    <AlertDialogDescription>
                        {entry !== null &&
                            (forOtherMember
                                ? t('time.delete.bodyMember', {
                                      start: formatTime(
                                          entry.startedAt,
                                          timezone,
                                          timeFormat,
                                      ),
                                      end: formatTime(
                                          entry.endedAt,
                                          timezone,
                                          timeFormat,
                                      ),
                                      project:
                                          entry.project?.name ??
                                          t('time.rows.pto'),
                                  })
                                : t('time.delete.bodySelf', {
                                      start: formatTime(
                                          entry.startedAt,
                                          timezone,
                                          timeFormat,
                                      ),
                                      end: formatTime(
                                          entry.endedAt,
                                          timezone,
                                          timeFormat,
                                      ),
                                      project:
                                          entry.project?.name ??
                                          t('time.rows.pto'),
                                  }))}
                    </AlertDialogDescription>
                </AlertDialogHeader>

                <div className="flex flex-col gap-2">
                    <Label htmlFor="delete-entry-reason">
                        {t('time.delete.reasonLabel')}
                    </Label>
                    <Input
                        id="delete-entry-reason"
                        maxLength={500}
                        value={reason}
                        onChange={(event) => setReason(event.target.value)}
                        placeholder={t('time.delete.reasonPlaceholder')}
                    />
                </div>

                <AlertDialogFooter>
                    <AlertDialogCancel>
                        {t('time.delete.keep')}
                    </AlertDialogCancel>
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
                        {t('time.delete.confirm')}
                    </AlertDialogAction>
                </AlertDialogFooter>
            </AlertDialogContent>
        </AlertDialog>
    );
}
