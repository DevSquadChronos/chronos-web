import { router } from '@inertiajs/react';
import { useState } from 'react';
import InputError from '@/components/input-error';
import TimeDoctorImportCounts from '@/components/organization-settings/time-doctor-import-counts';
import TimeDoctorImportItemsList from '@/components/organization-settings/time-doctor-import-items';
import { Badge } from '@/components/ui/badge';
import { Button } from '@/components/ui/button';
import { Card, CardContent } from '@/components/ui/card';
import { Spinner } from '@/components/ui/spinner';
import { statusLabels, statusVariants } from '@/lib/time-doctor';
import { resume } from '@/routes/integrations/time-doctor/imports';
import type {
    TimeDoctorImportItems,
    TimeDoctorImportProps,
} from '@/types/time-doctor';

type Props = {
    readonly organization: { readonly slug: string };
    readonly timeDoctorImport: TimeDoctorImportProps;
    readonly items: TimeDoctorImportItems | null;
    readonly credentialsStored: boolean;
};

const dateTimeFormat = new Intl.DateTimeFormat(undefined, {
    dateStyle: 'medium',
    timeStyle: 'short',
});
const dateFormat = new Intl.DateTimeFormat(undefined, { dateStyle: 'medium' });

function formatDateTime(value: string | null): string {
    return value === null ? '—' : dateTimeFormat.format(new Date(value));
}

export default function TimeDoctorImportSummary({
    organization,
    timeDoctorImport,
    items,
    credentialsStored,
}: Props) {
    const [resuming, setResuming] = useState(false);
    const [resumeError, setResumeError] = useState<string | undefined>();

    function resumeImport() {
        router.post(
            resume.url({
                organization: organization.slug,
                timeDoctorImport: timeDoctorImport.id,
            }),
            {},
            {
                preserveScroll: true,
                onStart: () => {
                    setResuming(true);
                    setResumeError(undefined);
                },
                onError: (errors) => setResumeError(errors.import),
                onFinish: () => setResuming(false),
            },
        );
    }

    return (
        <Card>
            <CardContent className="flex flex-col gap-6">
                <div className="flex flex-wrap items-center justify-between gap-2">
                    <div className="flex items-center gap-2">
                        <h2 className="text-base font-medium">Latest import</h2>
                        <Badge
                            variant={statusVariants[timeDoctorImport.status]}
                        >
                            {statusLabels[timeDoctorImport.status]}
                        </Badge>
                    </div>

                    {timeDoctorImport.status === 'failed' && (
                        <Button
                            type="button"
                            variant="outline-neutral"
                            disabled={resuming || !credentialsStored}
                            onClick={resumeImport}
                        >
                            {resuming && <Spinner />}
                            Resume import
                        </Button>
                    )}
                </div>

                {timeDoctorImport.status === 'failed' && !credentialsStored && (
                    <p className="text-sm text-muted-foreground">
                        Reconnect Time Doctor to resume this import.
                    </p>
                )}

                <InputError message={resumeError} />

                {timeDoctorImport.lastError !== null && (
                    <p className="text-sm text-destructive">
                        {timeDoctorImport.lastError}
                    </p>
                )}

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
                            {formatDateTime(
                                timeDoctorImport.startedAt ??
                                    timeDoctorImport.createdAt,
                            )}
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

                {items !== null && (
                    <div className="flex flex-col gap-3">
                        <TimeDoctorImportItemsList
                            title="Failed"
                            list={items.failed}
                        />
                        <TimeDoctorImportItemsList
                            title="Skipped"
                            list={items.skipped}
                        />
                    </div>
                )}
            </CardContent>
        </Card>
    );
}
