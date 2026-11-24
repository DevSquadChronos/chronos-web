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
import { useFormat } from '@/lib/format';
import { formatTime, timeFormatFor } from '@/lib/time-entries';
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
    const { t } = useTranslation();
    const { locale } = useFormat();
    const timeFormat = timeFormatFor(locale);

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
                        {t('time.overwrite.title')}
                    </AlertDialogTitle>
                    <AlertDialogDescription>
                        {t('time.overwrite.description')}
                    </AlertDialogDescription>
                </AlertDialogHeader>

                <ul className="flex flex-col gap-1 text-sm text-foreground">
                    {conflicts.map((band) => (
                        <li key={band.id} className="tabular-nums">
                            {formatTime(band.startedAt, timezone, timeFormat)}{' '}
                            –{' '}
                            {formatTime(band.endedAt, timezone, timeFormat)}{' '}
                            <span className="text-muted-foreground">
                                ({band.label})
                            </span>
                        </li>
                    ))}
                </ul>

                <AlertDialogFooter>
                    <AlertDialogCancel>
                        {t('time.overwrite.keepEditing')}
                    </AlertDialogCancel>
                    <AlertDialogAction
                        variant="danger"
                        disabled={processing}
                        onClick={(event) => {
                            event.preventDefault();
                            onConfirm();
                        }}
                    >
                        {t('time.overwrite.confirm')}
                    </AlertDialogAction>
                </AlertDialogFooter>
            </AlertDialogContent>
        </AlertDialog>
    );
}
