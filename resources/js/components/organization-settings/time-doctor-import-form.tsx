import { useForm } from '@inertiajs/react';
import type { SubmitEvent } from 'react';
import { useTranslation } from 'react-i18next';
import InputError from '@/components/input-error';
import { Button } from '@/components/ui/button';
import { Card, CardContent } from '@/components/ui/card';
import { Input } from '@/components/ui/input';
import { Label } from '@/components/ui/label';
import { Spinner } from '@/components/ui/spinner';
import { store } from '@/routes/integrations/time-doctor/imports';

type Props = {
    readonly organization: { readonly slug: string };
    readonly credentialsStored: boolean;
    readonly importActive: boolean;
    readonly hasPreviousImport: boolean;
};

function todayLocal(): string {
    return new Intl.DateTimeFormat('en-CA').format(new Date());
}

function oneYearAgoLocal(): string {
    const date = new Date();
    date.setFullYear(date.getFullYear() - 1);

    return new Intl.DateTimeFormat('en-CA').format(date);
}

function disabledReason(
    credentialsStored: boolean,
    importActive: boolean,
    t: (key: string) => string,
): string | null {
    if (importActive) {
        return t('An import is already running.');
    }

    if (!credentialsStored) {
        return t('Reconnect Time Doctor to run another import.');
    }

    return null;
}

export default function TimeDoctorImportForm({
    organization,
    credentialsStored,
    importActive,
    hasPreviousImport,
}: Props) {
    const { t } = useTranslation();
    const form = useForm({ start_date: '' });
    const reason = disabledReason(credentialsStored, importActive, t);
    const disabled = reason !== null || form.processing;

    function submit(event: SubmitEvent<HTMLFormElement>) {
        event.preventDefault();

        form.transform((data) => ({ start_date: data.start_date || null }));
        form.submit(store({ organization: organization.slug }), {
            preserveScroll: true,
        });
    }

    return (
        <Card>
            <CardContent>
                <form onSubmit={submit} className="flex flex-col gap-4">
                    <div className="space-y-0.5">
                        <h2 className="text-base font-medium">
                            {t('Import data')}
                        </h2>
                        <p className="text-sm text-muted-foreground">
                            {t(
                                'Import users, projects, tasks and time entries from Time Doctor.',
                            )}
                        </p>
                    </div>

                    <div className="flex flex-wrap items-end gap-4">
                        <div className="flex min-w-48 flex-col gap-2">
                            <Label htmlFor="time-doctor-start-date">
                                {t('Start date')}
                            </Label>
                            <Input
                                id="time-doctor-start-date"
                                type="date"
                                size="sm"
                                min={oneYearAgoLocal()}
                                max={todayLocal()}
                                value={form.data.start_date}
                                disabled={disabled}
                                onChange={(event) =>
                                    form.setData(
                                        'start_date',
                                        event.target.value,
                                    )
                                }
                            />
                        </div>

                        <Button type="submit" disabled={disabled}>
                            {form.processing && <Spinner />}
                            {hasPreviousImport
                                ? t('Run again')
                                : t('Start import')}
                        </Button>
                    </div>

                    <p className="text-sm text-muted-foreground">
                        {t(
                            'Imports up to 1 year of history. Leave empty to import the last year.',
                        )}
                    </p>

                    {reason !== null && (
                        <p className="text-sm text-muted-foreground">
                            {reason}
                        </p>
                    )}

                    <InputError message={form.errors.start_date} />
                    <InputError
                        message={(form.errors as Record<string, string>).import}
                    />
                </form>
            </CardContent>
        </Card>
    );
}
