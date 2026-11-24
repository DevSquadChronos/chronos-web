import { Head, Link, router, usePage, usePoll } from '@inertiajs/react';
import type { TFunction } from 'i18next';
import { ChevronRight, Ellipsis, Plug, RefreshCw, Unplug } from 'lucide-react';
import { useEffect, useRef, useState } from 'react';
import { useTranslation } from 'react-i18next';
import { toast } from 'sonner';
import ConnectJiraSheet from '@/components/organization-settings/connect-jira-sheet';
import DisconnectJiraDialog from '@/components/organization-settings/disconnect-jira-dialog';
import JiraProjectsList from '@/components/organization-settings/jira-projects-list';
import { Badge } from '@/components/ui/badge';
import { Button } from '@/components/ui/button';
import { Card, CardContent } from '@/components/ui/card';
import {
    DropdownMenu,
    DropdownMenuContent,
    DropdownMenuItem,
    DropdownMenuTrigger,
} from '@/components/ui/dropdown-menu';
import { Spinner } from '@/components/ui/spinner';
import { useFormat } from '@/lib/format';
import { jira as jiraIntegration } from '@/lib/integrations';
import {
    formatTimeOfDay,
    localDateOf,
    resolveBrowserTimezone,
    todayIn,
} from '@/lib/time-entries';
import { formatOccurredAt } from '@/lib/usb-devices';
import { index as integrationsIndex } from '@/routes/integrations';
import { sync } from '@/routes/integrations/jira';
import { link, rate } from '@/routes/integrations/jira/projects';
import type { Organization } from '@/types';
import type {
    JiraConnectionProps,
    JiraIntegrationPageProps,
    JiraProjectRow,
    JiraSyncStatus,
} from '@/types/jira';

type PageProps = {
    organizations: Organization[];
    currentOrganizationId: number | null;
};

function syncCompleteMessage(
    previousLastSyncedAt: string | null,
    projects: JiraProjectRow[],
    t: TFunction,
): string {
    if (previousLastSyncedAt === null) {
        return t('orgSettings.jira.toast.connected', {
            count: projects.length,
        });
    }

    const newProjects = projects.filter((project) => project.isNew).length;

    if (newProjects === 0) {
        return t('orgSettings.jira.toast.syncNoNewProjects');
    }

    return t('orgSettings.jira.toast.syncNewProjects', {
        count: newProjects,
    });
}

export default function JiraIntegration({
    jira,
    jiraProjects,
    chronosProjects,
}: Readonly<JiraIntegrationPageProps>) {
    const { t } = useTranslation();
    const { date, locale } = useFormat();
    const { organizations, currentOrganizationId } = usePage<PageProps>().props;
    const currentOrganization = organizations.find(
        (organization) => organization.id === currentOrganizationId,
    );
    const [connectOpen, setConnectOpen] = useState(false);
    const [connecting, setConnecting] = useState(false);
    const [disconnectOpen, setDisconnectOpen] = useState(false);
    const [syncPosting, setSyncPosting] = useState(false);
    const [linkingId, setLinkingId] = useState<number | null>(null);
    const [ratingId, setRatingId] = useState<number | null>(null);
    const isRunning = jira?.syncStatus === 'running';
    const previousSync = useRef<{
        syncStatus: JiraSyncStatus | undefined;
        lastSyncedAt: string | null;
    }>({
        syncStatus: jira?.syncStatus,
        lastSyncedAt: jira?.lastSyncedAt ?? null,
    });

    const { start, stop } = usePoll(
        2000,
        { only: ['jira', 'jiraProjects'] },
        { autoStart: false },
    );

    useEffect(() => {
        if (isRunning) {
            start();
        } else {
            stop();
        }
    }, [isRunning, start, stop]);

    useEffect(() => {
        function refreshChronosProjects() {
            if (globalThis.document.visibilityState === 'visible') {
                router.reload({ only: ['chronosProjects'] });
            }
        }

        globalThis.document.addEventListener(
            'visibilitychange',
            refreshChronosProjects,
        );

        return () =>
            globalThis.document.removeEventListener(
                'visibilitychange',
                refreshChronosProjects,
            );
    }, []);

    useEffect(() => {
        const previous = previousSync.current;

        previousSync.current = {
            syncStatus: jira?.syncStatus,
            lastSyncedAt: jira?.lastSyncedAt ?? null,
        };

        if (previous.syncStatus !== 'running' || jira === null) {
            return;
        }

        if (jira.syncStatus === 'completed') {
            toast.success(
                syncCompleteMessage(previous.lastSyncedAt, jiraProjects, t),
            );
        }

        if (jira.syncStatus === 'failed' && jira.lastSyncError !== null) {
            toast.error(t('orgSettings.jira.toast.syncFailed'));
        }
    }, [jira, jiraProjects, t]);

    if (!currentOrganization) {
        return null;
    }

    function lastSyncLabel(connection: JiraConnectionProps): string {
        if (connection.syncStatus === 'running') {
            return t('misc.syncing');
        }

        if (connection.lastSyncedAt === null) {
            return '—';
        }

        const timezone = resolveBrowserTimezone();

        if (
            localDateOf(connection.lastSyncedAt, timezone) === todayIn(timezone)
        ) {
            return t('orgSettings.jira.todayAt', {
                time: formatTimeOfDay(
                    connection.lastSyncedAt,
                    timezone,
                    locale,
                ),
            });
        }

        return formatOccurredAt(connection.lastSyncedAt, locale);
    }

    function connectedByLabel(connection: JiraConnectionProps): string {
        const connectedOn = date(connection.connectedAt, {
            dateStyle: 'medium',
        });

        return connection.connectedBy === null
            ? connectedOn
            : `${connection.connectedBy} · ${connectedOn}`;
    }

    const Icon = jiraIntegration.icon;
    const syncing = isRunning || syncPosting;

    function syncNow() {
        if (!currentOrganization) {
            return;
        }

        router.post(
            sync.url({ organization: currentOrganization.slug }),
            {},
            {
                preserveScroll: true,
                onStart: () => setSyncPosting(true),
                onFinish: () => setSyncPosting(false),
            },
        );
    }

    function linkProject(project: JiraProjectRow, projectId: number | null) {
        if (!currentOrganization || project.chronosProjectId === projectId) {
            return;
        }

        router.put(
            link.url({
                organization: currentOrganization.slug,
                jiraProject: project.id,
            }),
            { project_id: projectId },
            {
                preserveScroll: true,
                preserveState: true,
                only: ['jiraProjects'],
                onStart: () => setLinkingId(project.id),
                onFinish: () => setLinkingId(null),
            },
        );
    }

    function updateRate(project: JiraProjectRow, hoursPerPoint: number | null) {
        if (!currentOrganization) {
            return;
        }

        router.put(
            rate.url({
                organization: currentOrganization.slug,
                jiraProject: project.id,
            }),
            { hours_per_point: hoursPerPoint },
            {
                preserveScroll: true,
                preserveState: true,
                only: ['jiraProjects'],
                onStart: () => setRatingId(project.id),
                onFinish: () => setRatingId(null),
            },
        );
    }

    return (
        <>
            <Head title={t(jiraIntegration.nameKey)} />

            <div className="flex flex-col gap-4">
                <nav aria-label={t('orgSettings.jira.breadcrumbLabel')}>
                    <ol className="flex items-center gap-1.5 text-sm text-muted-foreground">
                        <li>
                            <Link
                                href={integrationsIndex({
                                    organization: currentOrganization.slug,
                                })}
                                className="hover:text-foreground"
                            >
                                {t('orgSettings.integrations.title')}{' '}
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
                                {t(jiraIntegration.nameKey)}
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
                                        {t(jiraIntegration.nameKey)}
                                    </h2>
                                    {jira ? (
                                        <Badge variant="green">
                                            {t('misc.connected')}
                                        </Badge>
                                    ) : (
                                        <Badge variant="neutral">
                                            {t('misc.notConnected')}
                                        </Badge>
                                    )}
                                </div>
                                <p className="text-sm text-pretty text-muted-foreground">
                                    {t(jiraIntegration.descriptionKey)}
                                </p>
                            </div>

                            {jira ? (
                                <div className="flex items-center gap-2">
                                    <Button
                                        type="button"
                                        variant="outline-neutral"
                                        disabled={syncing}
                                        onClick={syncNow}
                                    >
                                        <RefreshCw
                                            className={
                                                syncing
                                                    ? 'animate-spin'
                                                    : undefined
                                            }
                                        />
                                        {syncing
                                            ? t('misc.syncing')
                                            : t('misc.syncNow')}
                                    </Button>

                                    <DropdownMenu>
                                        <DropdownMenuTrigger asChild>
                                            <Button
                                                type="button"
                                                variant="ghost"
                                                size="icon"
                                                aria-label={t(
                                                    'orgSettings.jira.actionsLabel',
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
                                                {t('misc.disconnect')}{' '}
                                            </DropdownMenuItem>
                                        </DropdownMenuContent>
                                    </DropdownMenu>
                                </div>
                            ) : (
                                <Button
                                    type="button"
                                    disabled={connecting}
                                    onClick={() => setConnectOpen(true)}
                                >
                                    {connecting ? <Spinner /> : <Plug />}
                                    {connecting
                                        ? t('orgSettings.jira.connecting')
                                        : t('orgSettings.jira.connect')}
                                </Button>
                            )}
                        </div>

                        {jira && (
                            <dl className="grid gap-4 border-t pt-6 text-sm @min-[640px]:grid-cols-3">
                                <div className="flex min-w-0 flex-col gap-1">
                                    <dt className="text-muted-foreground">
                                        {t('orgSettings.jira.site')}{' '}
                                    </dt>
                                    <dd className="font-medium break-words">
                                        {jira.site}
                                    </dd>
                                </div>
                                <div className="flex min-w-0 flex-col gap-1">
                                    <dt className="text-muted-foreground">
                                        {t(
                                            'orgSettings.jira.connectedByLabel',
                                        )}{' '}
                                    </dt>
                                    <dd className="font-medium break-words">
                                        {connectedByLabel(jira)}
                                    </dd>
                                </div>
                                <div className="flex min-w-0 flex-col gap-1">
                                    <dt className="text-muted-foreground">
                                        {t('orgSettings.jira.lastSync')}{' '}
                                    </dt>
                                    <dd className="font-medium">
                                        {lastSyncLabel(jira)}
                                    </dd>
                                </div>
                            </dl>
                        )}
                    </CardContent>
                </Card>

                {jira && (
                    <JiraProjectsList
                        jira={jira}
                        projects={jiraProjects}
                        chronosProjects={chronosProjects}
                        syncing={syncing}
                        linkingId={linkingId}
                        ratingId={ratingId}
                        onSync={syncNow}
                        onLink={linkProject}
                        onUpdateRate={updateRate}
                    />
                )}
            </div>

            {jira ? (
                <DisconnectJiraDialog
                    open={disconnectOpen}
                    onOpenChange={setDisconnectOpen}
                    organization={currentOrganization}
                    site={jira.site}
                />
            ) : (
                <ConnectJiraSheet
                    open={connectOpen}
                    onOpenChange={setConnectOpen}
                    organization={currentOrganization}
                    onConnectingChange={setConnecting}
                />
            )}
        </>
    );
}
