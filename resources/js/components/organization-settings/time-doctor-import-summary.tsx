import TimeDoctorImportCounts from '@/components/organization-settings/time-doctor-import-counts';
import TimeDoctorImportRecords from '@/components/organization-settings/time-doctor-import-items';
import { Badge } from '@/components/ui/badge';
import { Card, CardContent } from '@/components/ui/card';
import { stateLabels, stateVariants } from '@/lib/time-doctor';
import type { TimeDoctorImportProps } from '@/types/time-doctor';

type Props = {
    readonly timeDoctorImport: TimeDoctorImportProps;
};

const dateTimeFormat = new Intl.DateTimeFormat(undefined, {
    dateStyle: 'medium',
    timeStyle: 'short',
});
const dateFormat = new Intl.DateTimeFormat(undefined, { dateStyle: 'medium' });

function formatDateTime(value: string | null): string {
    return value === null ? '—' : dateTimeFormat.format(new Date(value));
}

export default function TimeDoctorImportSummary({ timeDoctorImport }: Props) {
    return (
        <Card>
            <CardContent className="flex flex-col gap-6">
                <div className="flex items-center gap-2">
                    <h2 className="text-base font-medium">Latest import</h2>
                    <Badge variant={stateVariants[timeDoctorImport.state]}>
                        {stateLabels[timeDoctorImport.state]}
                    </Badge>
                </div>

                <dl className="grid gap-4 text-sm @min-[640px]:grid-cols-4">
                    <div className="flex min-w-0 flex-col gap-1">
                        <dt className="text-muted-foreground">Started by</dt>
                        <dd className="font-medium break-words">
                            {timeDoctorImport.startedBy ?? 'A former member'}
                        </dd>
                    </div>
                    <div className="flex min-w-0 flex-col gap-1">
                        <dt className="text-muted-foreground">Started</dt>
                        <dd className="font-medium">
                            {formatDateTime(timeDoctorImport.startedAt)}
                        </dd>
                    </div>
                    <div className="flex min-w-0 flex-col gap-1">
                        <dt className="text-muted-foreground">Finished</dt>
                        <dd className="font-medium">
                            {formatDateTime(timeDoctorImport.finishedAt)}
                        </dd>
                    </div>
                    <div className="flex min-w-0 flex-col gap-1">
                        <dt className="text-muted-foreground">Start date</dt>
                        <dd className="font-medium">
                            {timeDoctorImport.startDate === null
                                ? 'Full history'
                                : dateFormat.format(
                                      new Date(
                                          `${timeDoctorImport.startDate}T00:00:00`,
                                      ),
                                  )}
                        </dd>
                    </div>
                </dl>

                <TimeDoctorImportCounts rows={timeDoctorImport.summary} />

                {timeDoctorImport.notes.length > 0 && (
                    <ul className="flex flex-col gap-1 text-sm text-muted-foreground">
                        {timeDoctorImport.notes.map((note) => (
                            <li key={note}>{note}</li>
                        ))}
                    </ul>
                )}

                <div className="flex flex-col gap-3">
                    <TimeDoctorImportRecords
                        title="Failed"
                        list={timeDoctorImport.failed}
                    />
                    <TimeDoctorImportRecords
                        title="Skipped"
                        list={timeDoctorImport.skipped}
                    />
                </div>
            </CardContent>
        </Card>
    );
}
