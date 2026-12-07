import { useTranslation } from 'react-i18next';
import TimeDoctorImportCounts from '@/components/organization-settings/time-doctor-import-counts';
import TimeDoctorImportRecords from '@/components/organization-settings/time-doctor-import-items';
import { Badge } from '@/components/ui/badge';
import { Card, CardContent } from '@/components/ui/card';
import { useFormat } from '@/lib/format';
import { stateLabels, stateVariants } from '@/lib/time-doctor';
import type { TimeDoctorImportProps } from '@/types/time-doctor';

type Props = {
    readonly timeDoctorImport: TimeDoctorImportProps;
};

export default function TimeDoctorImportSummary({ timeDoctorImport }: Props) {
    const { t } = useTranslation();
    const { date } = useFormat();

    function formatDateTime(value: string | null): string {
        return value === null
            ? '—'
            : date(value, { dateStyle: 'medium', timeStyle: 'short' });
    }

    return (
        <Card>
            <CardContent className="flex flex-col gap-6">
                <div className="flex items-center gap-2">
                    <h2 className="text-base font-medium">
                        {t('Latest import')}
                    </h2>
                    <Badge variant={stateVariants[timeDoctorImport.state]}>
                        {t(stateLabels[timeDoctorImport.state])}
                    </Badge>
                </div>

                <dl className="grid gap-4 text-sm @min-[640px]:grid-cols-4">
                    <div className="flex min-w-0 flex-col gap-1">
                        <dt className="text-muted-foreground">
                            {t('Started by')}
                        </dt>
                        <dd className="font-medium break-words">
                            {timeDoctorImport.startedBy ?? t('A former member')}
                        </dd>
                    </div>
                    <div className="flex min-w-0 flex-col gap-1">
                        <dt className="text-muted-foreground">
                            {t('Started')}
                        </dt>
                        <dd className="font-medium">
                            {formatDateTime(timeDoctorImport.startedAt)}
                        </dd>
                    </div>
                    <div className="flex min-w-0 flex-col gap-1">
                        <dt className="text-muted-foreground">
                            {t('Finished')}
                        </dt>
                        <dd className="font-medium">
                            {formatDateTime(timeDoctorImport.finishedAt)}
                        </dd>
                    </div>
                    <div className="flex min-w-0 flex-col gap-1">
                        <dt className="text-muted-foreground">
                            {t('Start date')}
                        </dt>
                        <dd className="font-medium">
                            {timeDoctorImport.startDate === null
                                ? t('Full history')
                                : date(
                                      `${timeDoctorImport.startDate}T00:00:00`,
                                      { dateStyle: 'medium' },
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
                        title={t('Failed')}
                        list={timeDoctorImport.failed}
                    />
                    <TimeDoctorImportRecords
                        title={t('Skipped')}
                        list={timeDoctorImport.skipped}
                    />
                </div>
            </CardContent>
        </Card>
    );
}
