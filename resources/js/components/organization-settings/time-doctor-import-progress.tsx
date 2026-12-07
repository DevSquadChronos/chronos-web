import { useTranslation } from 'react-i18next';
import { Card, CardContent } from '@/components/ui/card';
import { Spinner } from '@/components/ui/spinner';
import { entityLabels } from '@/lib/time-doctor';
import type { TimeDoctorImportProps } from '@/types/time-doctor';
import TimeDoctorImportCounts from './time-doctor-import-counts';

type Props = {
    readonly timeDoctorImport: TimeDoctorImportProps;
};

export default function TimeDoctorImportProgress({ timeDoctorImport }: Props) {
    const { t } = useTranslation();
    const { phase, progress, processedJobs, totalJobs } = timeDoctorImport;
    const label =
        phase === null
            ? t('Waiting to start…')
            : t('Importing {{entity}}…', {
                  entity: t(entityLabels[phase]).toLocaleLowerCase(),
              });

    return (
        <Card>
            <CardContent className="flex flex-col gap-4">
                <div className="flex items-center justify-between gap-2">
                    <h2 className="flex items-center gap-2 text-base font-medium">
                        <Spinner />
                        {label}
                    </h2>
                    <span className="text-sm text-muted-foreground tabular-nums">
                        {t('{{processed}} of {{total}} steps', {
                            processed: processedJobs,
                            total: totalJobs,
                        })}
                    </span>
                </div>

                <progress
                    value={progress}
                    max={100}
                    aria-label={t('Import progress')}
                    className="h-2 w-full overflow-hidden rounded-full [&::-moz-progress-bar]:bg-primary [&::-webkit-progress-bar]:bg-muted [&::-webkit-progress-value]:bg-primary"
                >
                    {progress}%
                </progress>

                <TimeDoctorImportCounts rows={timeDoctorImport.summary} />
            </CardContent>
        </Card>
    );
}
