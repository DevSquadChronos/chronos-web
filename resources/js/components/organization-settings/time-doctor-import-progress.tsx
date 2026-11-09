import { Card, CardContent } from '@/components/ui/card';
import { Spinner } from '@/components/ui/spinner';
import { phaseLabels } from '@/lib/time-doctor';
import type { TimeDoctorImportProps } from '@/types/time-doctor';
import TimeDoctorImportCounts from './time-doctor-import-counts';

type Props = {
    readonly timeDoctorImport: TimeDoctorImportProps;
};

export default function TimeDoctorImportProgress({ timeDoctorImport }: Props) {
    const { completedSteps, totalSteps, currentPhase, status } =
        timeDoctorImport;
    const percent =
        totalSteps === 0
            ? 0
            : Math.min(100, Math.round((completedSteps / totalSteps) * 100));
    const label =
        status === 'pending'
            ? 'Waiting to start…'
            : `Importing ${currentPhase === null ? '' : phaseLabels[currentPhase].toLowerCase()}…`;

    return (
        <Card>
            <CardContent className="flex flex-col gap-4">
                <div className="flex items-center justify-between gap-2">
                    <h2 className="flex items-center gap-2 text-base font-medium">
                        <Spinner />
                        {label}
                    </h2>
                    <span className="text-sm text-muted-foreground tabular-nums">
                        {completedSteps} of {totalSteps} steps
                    </span>
                </div>

                <progress
                    value={completedSteps}
                    max={Math.max(totalSteps, 1)}
                    aria-label="Import progress"
                    className="h-2 w-full overflow-hidden rounded-full [&::-moz-progress-bar]:bg-primary [&::-webkit-progress-bar]:bg-muted [&::-webkit-progress-value]:bg-primary"
                >
                    {percent}%
                </progress>

                <TimeDoctorImportCounts rows={timeDoctorImport.summary} />
            </CardContent>
        </Card>
    );
}
