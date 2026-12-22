import { useState } from 'react';
import { useTranslation } from 'react-i18next';
import ConfirmDialog from '@/components/confirm-dialog';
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
        <ConfirmDialog
            open={open}
            onOpenChange={(next) => {
                if (!next) {
                    setReason('');
                    onCancel();
                }
            }}
            title={t('Remove this entry?')}
            description={
                entry !== null &&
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
                              project: entry.project?.name ?? t('PTO'),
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
                              project: entry.project?.name ?? t('PTO'),
                          },
                      ))
            }
            cancelLabel={t('Keep it')}
            confirmLabel={t('Remove entry')}
            variant="danger"
            confirmDisabled={processing || reason.trim() === ''}
            keepOpenOnConfirm
            onConfirm={() => {
                if (entry !== null) {
                    onConfirm(entry, reason);
                }
            }}
        >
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
        </ConfirmDialog>
    );
}
