import { Card, CardContent } from '@/components/ui/card';
import { Spinner } from '@/components/ui/spinner';
import { entityLabels } from '@/lib/time-doctor';
import type { TimeDoctorImportProps } from '@/types/time-doctor';
import TimeDoctorImportCounts from './time-doctor-import-counts';

type Props = {
    readonly timeDoctorImport: TimeDoctorImportProps;
};

export default function TimeDoctorImportProgress({ timeDoctorImport }: Props) {
    const { phase, progress, processedJobs, totalJobs } = timeDoctorImport;
    const label =
        phase === null
            ? 'Waiting to start…'
            : `Importing ${entityLabels[phase].toLowerCase()}…`;

    return (
        <Card>
            <CardContent className="flex flex-col gap-4">
                <div className="flex items-center justify-between gap-2">
                    <h2 className="flex items-center gap-2 text-base font-medium">
                        <Spinner />
                        {label}
                    </h2>
                    <span className="text-sm text-muted-foreground tabular-nums">
                        {processedJobs} of {totalJobs} steps
                    </span>
                </div>

                <progress
                    value={progress}
                    max={100}
                    aria-label="Import progress"
                    className="h-2 w-full overflow-hidden rounded-full [&::-moz-progress-bar]:bg-primary [&::-webkit-progress-bar]:bg-muted [&::-webkit-progress-value]:bg-primary"
                >
                    {progress}%
                </progress>

                <TimeDoctorImportCounts rows={timeDoctorImport.summary} />
            </CardContent>
        </Card>
    );
}
