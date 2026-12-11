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
                        {t('Remove this entry?')}
                    </AlertDialogTitle>
                    <AlertDialogDescription>
                        {entry !== null &&
                            (forOtherMember
                                ? t(
                                      "The {{start}}–{{end}} entry on {{project}} stops counting towards this member's tracked time. Its screenshots are kept.",
                                      {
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
                                              entry.project?.name ?? t('PTO'),
                                      },
                                  )
                                : t(
                                      'The {{start}}–{{end}} entry on {{project}} stops counting towards your tracked time. Its screenshots are kept.',
                                      {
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
                                              entry.project?.name ?? t('PTO'),
                                      },
                                  ))}
                    </AlertDialogDescription>
                </AlertDialogHeader>

                <div className="flex flex-col gap-2">
                    <Label htmlFor="delete-entry-reason">
                        {t('Reason (required)')}
                    </Label>
                    <Input
                        id="delete-entry-reason"
                        maxLength={500}
                        value={reason}
                        onChange={(event) => setReason(event.target.value)}
                        placeholder={t('Why is this entry wrong?')}
                    />
                </div>

                <AlertDialogFooter>
                    <AlertDialogCancel>{t('Keep it')}</AlertDialogCancel>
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
                        {t('Remove entry')}
                    </AlertDialogAction>
                </AlertDialogFooter>
            </AlertDialogContent>
        </AlertDialog>
    );
}
