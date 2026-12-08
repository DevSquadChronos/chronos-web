import { Head, Link, usePage } from '@inertiajs/react';
import { ChevronRight, Ellipsis, Plug, Unplug } from 'lucide-react';
import { useState } from 'react';
import { useTranslation } from 'react-i18next';
import ConnectTimeDoctorSheet from '@/components/organization-settings/connect-time-doctor-sheet';
import DisconnectTimeDoctorDialog from '@/components/organization-settings/disconnect-time-doctor-dialog';
import TimeDoctorImportForm from '@/components/organization-settings/time-doctor-import-form';
import TimeDoctorImportLive from '@/components/organization-settings/time-doctor-import-live';
import TimeDoctorImportProgress from '@/components/organization-settings/time-doctor-import-progress';
import TimeDoctorImportSummary from '@/components/organization-settings/time-doctor-import-summary';
import { Badge } from '@/components/ui/badge';
import { Button } from '@/components/ui/button';
import { Card, CardContent } from '@/components/ui/card';
import {
    DropdownMenu,
    DropdownMenuContent,
    DropdownMenuItem,
    DropdownMenuTrigger,
} from '@/components/ui/dropdown-menu';
import { useIsClient } from '@/hooks/use-is-client';
import { useLiveTimeDoctorImport } from '@/hooks/use-live-time-doctor-import';
import { useFormat } from '@/lib/format';
import { timeDoctor as timeDoctorIntegration } from '@/lib/integrations';
import { stateLabels } from '@/lib/time-doctor';
import { index as integrationsIndex } from '@/routes/integrations';
import type { Organization } from '@/types';
import type { TimeDoctorIntegrationPageProps } from '@/types/time-doctor';

type PageProps = {
    organizations: Organization[];
    currentOrganizationId: number | null;
};

export default function TimeDoctorIntegration({
    timeDoctor,
    timeDoctorImport: importProp,
}: Readonly<TimeDoctorIntegrationPageProps>) {
    const { t } = useTranslation();
    const { date } = useFormat();
    const { organizations, currentOrganizationId } = usePage<PageProps>().props;
    const currentOrganization = organizations.find(
        (organization) => organization.id === currentOrganizationId,
    );
    const [connectOpen, setConnectOpen] = useState(false);
    const [disconnectOpen, setDisconnectOpen] = useState(false);
    const isClient = useIsClient();
    const { timeDoctorImport, applyProgress } =
        useLiveTimeDoctorImport(importProp);
    const importActive =
        timeDoctorImport !== null && timeDoctorImport.state === 'running';

    if (!currentOrganization) {
        return null;
    }

    const Icon = timeDoctorIntegration.icon;
    const connectedOn =
        timeDoctor?.connectedAt == null
            ? null
            : date(timeDoctor.connectedAt, { dateStyle: 'medium' });

    return (
        <>
            <Head title={t(timeDoctorIntegration.nameKey)} />

            {isClient && (
                <TimeDoctorImportLive
                    organizationId={currentOrganization.id}
                    timeDoctorImport={timeDoctorImport}
                    onProgress={applyProgress}
                />
            )}

            <div className="flex flex-col gap-4">
                <nav aria-label={t('Breadcrumb')}>
                    <ol className="flex items-center gap-1.5 text-sm text-muted-foreground">
                        <li>
                            <Link
                                href={integrationsIndex({
                                    organization: currentOrganization.slug,
                                })}
                                className="hover:text-foreground"
                            >
                                {t('Integrations')}
                            </Link>
                        </li>
                        <li aria-hidden>
                            <ChevronRight className="size-4" />
                        </li>
                        <li>
                            <span
                                aria-current="page"
                                className="text-foreground"
                            >
                                {t(timeDoctorIntegration.nameKey)}
                            </span>
                        </li>
                    </ol>
                </nav>

                <Card>
                    <CardContent className="flex flex-col gap-6">
                        <div className="flex flex-wrap items-center gap-4">
                            <div className="flex size-12 shrink-0 items-center justify-center rounded-full bg-indigo-50 text-indigo-700 dark:bg-indigo-950 dark:text-indigo-300">
                                <Icon className="size-5" aria-hidden />
                            </div>

                            <div className="flex min-w-0 flex-[1_1_280px] flex-col gap-1">
                                <div className="flex items-center gap-2">
                                    <h2 className="font-semibold">
                                        {t(timeDoctorIntegration.nameKey)}
                                    </h2>
                                    {timeDoctor ? (
                                        <Badge variant="green">
                                            {t('Connected')}
                                        </Badge>
                                    ) : (
                                        <Badge variant="neutral">
                                            {t('Not connected')}
                                        </Badge>
                                    )}
                                </div>
                                <p className="text-sm text-pretty text-muted-foreground">
                                    {t(timeDoctorIntegration.descriptionKey)}
                                </p>
                            </div>

                            {timeDoctor ? (
                                <DropdownMenu>
                                    <DropdownMenuTrigger asChild>
                                        <Button
                                            type="button"
                                            variant="ghost"
                                            size="icon"
                                            aria-label={t(
                                                'Time Doctor actions',
                                            )}
                                        >
                                            <Ellipsis />
                                        </Button>
                                    </DropdownMenuTrigger>
                                    <DropdownMenuContent align="end">
                                        <DropdownMenuItem
                                            variant="destructive"
                                            onClick={() =>
                                                setDisconnectOpen(true)
                                            }
                                        >
                                            <Unplug />
                                            {t('Disconnect')}
                                        </DropdownMenuItem>
                                    </DropdownMenuContent>
                                </DropdownMenu>
                            ) : (
                                <Button
                                    type="button"
                                    onClick={() => setConnectOpen(true)}
                                >
                                    <Plug />
                                    {t('Connect Time Doctor')}
                                </Button>
                            )}
                        </div>

                        {timeDoctor && (
                            <dl className="grid gap-4 border-t pt-6 text-sm @min-[640px]:grid-cols-3">
                                <div className="flex min-w-0 flex-col gap-1">
                                    <dt className="text-muted-foreground">
                                        {t('Company')}
                                    </dt>
                                    <dd className="font-medium break-words">
                                        {timeDoctor.companyName}
                                    </dd>
                                </div>
                                <div className="flex min-w-0 flex-col gap-1">
                                    <dt className="text-muted-foreground">
                                        {t('Connected by')}
                                    </dt>
                                    <dd className="font-medium break-words">
                                        {timeDoctor.connectedBy ??
                                            t('A former member')}
                                        {connectedOn === null
                                            ? ''
                                            : ` · ${connectedOn}`}
                                    </dd>
                                </div>
                                <div className="flex min-w-0 flex-col gap-1">
                                    <dt className="text-muted-foreground">
                                        {t('Latest import')}
                                    </dt>
                                    <dd className="font-medium">
                                        {timeDoctorImport === null
                                            ? '—'
                                            : t(
                                                  stateLabels[
                                                      timeDoctorImport.state
                                                  ],
                                              )}
                                    </dd>
                                </div>
                            </dl>
                        )}
                    </CardContent>
                </Card>

                {timeDoctor && (
                    <TimeDoctorImportForm
                        organization={currentOrganization}
                        credentialsStored={timeDoctor.credentialsStored}
                        importActive={importActive}
                        hasPreviousImport={timeDoctorImport !== null}
                    />
                )}

                {timeDoctorImport !== null && importActive && (
                    <TimeDoctorImportProgress
                        timeDoctorImport={timeDoctorImport}
                    />
                )}

                {timeDoctorImport !== null && !importActive && (
                    <TimeDoctorImportSummary
                        timeDoctorImport={timeDoctorImport}
                    />
                )}
            </div>

            {timeDoctor ? (
                <DisconnectTimeDoctorDialog
                    open={disconnectOpen}
                    onOpenChange={setDisconnectOpen}
                    organization={currentOrganization}
                    importActive={importActive}
                />
            ) : (
                <ConnectTimeDoctorSheet
                    open={connectOpen}
                    onOpenChange={setConnectOpen}
                    organization={currentOrganization}
                    companies={null}
                    onConnected={() => setConnectOpen(false)}
                />
            )}
        </>
    );
}
