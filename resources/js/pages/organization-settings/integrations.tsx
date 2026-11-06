import { Head, Link, router, usePage } from '@inertiajs/react';
import { ChevronRight } from 'lucide-react';
import { useState } from 'react';
import type { ReactNode } from 'react';
import ConnectJiraSheet from '@/components/organization-settings/connect-jira-sheet';
import ConnectTimeDoctorSheet from '@/components/organization-settings/connect-time-doctor-sheet';
import type { TimeDoctorCompanyOption } from '@/components/organization-settings/connect-time-doctor-sheet';
import DisconnectTimeDoctorDialog from '@/components/organization-settings/disconnect-time-doctor-dialog';
import ExternalApiKeyDialog from '@/components/organization-settings/external-api-key-dialog';
import IntegrationCard from '@/components/organization-settings/integration-card';
import InvalidateExternalApiKeyDialog from '@/components/organization-settings/invalidate-external-api-key-dialog';
import RegenerateExternalApiKeyDialog from '@/components/organization-settings/regenerate-external-api-key-dialog';
import { Button } from '@/components/ui/button';
import { Spinner } from '@/components/ui/spinner';
import { integrations } from '@/lib/integrations';
import type { IntegrationId } from '@/lib/integrations';
import { store as storeExternalApiKey } from '@/routes/integrations/external-api';
import { show as jiraIntegration } from '@/routes/integrations/jira';
import type { Organization } from '@/types';

type OrganizationApiKey = {
    readonly connectedAt: string;
    readonly connectedBy: string | null;
    readonly lastUsedAt: string | null;
};

type TimeDoctorConnection = {
    readonly companyName: string;
    readonly connectedAt: string | null;
    readonly connectedBy: string | null;
    readonly credentialsStored: boolean;
    readonly latestImportStatus: string | null;
};

type Props = {
    readonly jiraConnected: boolean;
    readonly externalApi: OrganizationApiKey | null;
    readonly timeDoctor: TimeDoctorConnection | null;
    readonly timeDoctorCompanies: readonly TimeDoctorCompanyOption[] | null;
};

type PageProps = {
    organizations: Organization[];
    currentOrganizationId: number | null;
};

const dateFormat = new Intl.DateTimeFormat(undefined, { dateStyle: 'medium' });

function formatLastUsed(lastUsedAt: string | null): string {
    if (lastUsedAt === null) {
        return 'never';
    }

    const minutes = Math.round(
        (new Date(lastUsedAt).getTime() - Date.now()) / 60_000,
    );
    const relative = new Intl.RelativeTimeFormat(undefined, {
        numeric: 'auto',
    });

    if (Math.abs(minutes) < 60) {
        return relative.format(minutes, 'minute');
    }

    if (Math.abs(minutes) < 60 * 24) {
        return relative.format(Math.round(minutes / 60), 'hour');
    }

    return relative.format(Math.round(minutes / (60 * 24)), 'day');
}

function externalApiMeta(externalApi: OrganizationApiKey): string {
    const connectedOn = dateFormat.format(new Date(externalApi.connectedAt));
    const connectedBy = externalApi.connectedBy ?? 'a former member';

    return `Connected by ${connectedBy} on ${connectedOn} · Last used ${formatLastUsed(externalApi.lastUsedAt)}`;
}

function timeDoctorMeta(timeDoctor: TimeDoctorConnection): string {
    const connectedBy = timeDoctor.connectedBy ?? 'a former member';
    const connectedOn =
        timeDoctor.connectedAt === null
            ? ''
            : ` on ${dateFormat.format(new Date(timeDoctor.connectedAt))}`;

    return `Connected to ${timeDoctor.companyName} by ${connectedBy}${connectedOn}`;
}

export default function Integrations({
    jiraConnected,
    externalApi,
    timeDoctor,
    timeDoctorCompanies,
}: Props) {
    const page = usePage<PageProps>();
    const { organizations, currentOrganizationId } = page.props;
    const [connectJiraOpen, setConnectJiraOpen] = useState(false);
    const [connectTimeDoctorOpen, setConnectTimeDoctorOpen] = useState(
        timeDoctorCompanies !== null,
    );
    const [disconnectTimeDoctorOpen, setDisconnectTimeDoctorOpen] =
        useState(false);
    const [dismissedExternalApiKey, setDismissedExternalApiKey] = useState<
        string | null
    >(null);
    const [regenerateExternalApiKeyOpen, setRegenerateExternalApiKeyOpen] =
        useState(false);
    const [invalidateExternalApiKeyOpen, setInvalidateExternalApiKeyOpen] =
        useState(false);
    const [generatingExternalApiKey, setGeneratingExternalApiKey] =
        useState(false);
    const flashedExternalApiKey =
        typeof page.flash.externalApiKey === 'string'
            ? page.flash.externalApiKey
            : null;
    const externalApiKey =
        flashedExternalApiKey === dismissedExternalApiKey
            ? null
            : flashedExternalApiKey;
    const currentOrganization = organizations.find(
        (organization) => organization.id === currentOrganizationId,
    );

    if (!currentOrganization) {
        return null;
    }

    const jiraHref = jiraIntegration({
        organization: currentOrganization.slug,
    });

    const jiraAction = jiraConnected ? (
        <Button size="sm" variant="ghost" asChild>
            <Link href={jiraHref}>
                Manage
                <ChevronRight />
            </Link>
        </Button>
    ) : (
        <Button
            size="sm"
            variant="outline-neutral"
            onClick={() => setConnectJiraOpen(true)}
        >
            Connect
        </Button>
    );

    const generateExternalApiKey = () =>
        router.visit(
            storeExternalApiKey({ organization: currentOrganization.slug }),
            {
                preserveScroll: true,
                onStart: () => setGeneratingExternalApiKey(true),
                onFinish: () => setGeneratingExternalApiKey(false),
            },
        );

    const externalApiAction =
        externalApi === null ? (
            <Button
                size="sm"
                variant="outline-neutral"
                disabled={generatingExternalApiKey}
                onClick={generateExternalApiKey}
            >
                {generatingExternalApiKey && <Spinner />}
                Generate key
            </Button>
        ) : (
            <div className="flex gap-1">
                <Button
                    size="sm"
                    variant="ghost"
                    onClick={() => setRegenerateExternalApiKeyOpen(true)}
                >
                    Regenerate key
                </Button>
                <Button
                    size="sm"
                    variant="ghost"
                    onClick={() => setInvalidateExternalApiKeyOpen(true)}
                >
                    Invalidate
                </Button>
            </div>
        );

    const timeDoctorAction =
        timeDoctor === null ? (
            <Button
                size="sm"
                variant="outline-neutral"
                onClick={() => setConnectTimeDoctorOpen(true)}
            >
                Connect
            </Button>
        ) : (
            <Button
                size="sm"
                variant="ghost"
                onClick={() => setDisconnectTimeDoctorOpen(true)}
            >
                Disconnect
            </Button>
        );

    const connectedById: Partial<Record<IntegrationId, boolean>> = {
        jira: jiraConnected,
        'external-api': externalApi !== null,
        'time-doctor': timeDoctor !== null,
    };

    const actionById: Partial<Record<IntegrationId, ReactNode>> = {
        jira: jiraAction,
        'external-api': externalApiAction,
        'time-doctor': timeDoctorAction,
    };

    const metaById: Partial<Record<IntegrationId, string | null>> = {
        'external-api':
            externalApi === null ? null : externalApiMeta(externalApi),
        'time-doctor': timeDoctor === null ? null : timeDoctorMeta(timeDoctor),
    };

    return (
        <>
            <Head title="Integrations" />

            <div className="flex flex-col gap-4">
                <div className="space-y-0.5">
                    <h1 className="text-base font-medium">Integrations</h1>
                    <p className="text-sm text-muted-foreground">
                        Connect the tools your team works in.
                    </p>
                </div>

                <div className="grid gap-4 @min-[640px]:grid-cols-2 @min-[1024px]:grid-cols-3">
                    {integrations.map((integration) => (
                        <IntegrationCard
                            key={integration.id}
                            integration={integration}
                            connected={connectedById[integration.id] ?? false}
                            action={actionById[integration.id] ?? null}
                            meta={metaById[integration.id] ?? null}
                        />
                    ))}
                </div>
            </div>

            <ConnectJiraSheet
                open={connectJiraOpen}
                onOpenChange={setConnectJiraOpen}
                organization={currentOrganization}
            />

            <ConnectTimeDoctorSheet
                open={connectTimeDoctorOpen}
                onOpenChange={setConnectTimeDoctorOpen}
                organization={currentOrganization}
                companies={timeDoctorCompanies}
                onConnected={() => setConnectTimeDoctorOpen(false)}
            />

            <DisconnectTimeDoctorDialog
                open={disconnectTimeDoctorOpen}
                onOpenChange={setDisconnectTimeDoctorOpen}
                organization={currentOrganization}
            />

            <ExternalApiKeyDialog
                apiKey={externalApiKey}
                onClose={() => setDismissedExternalApiKey(externalApiKey)}
            />

            <RegenerateExternalApiKeyDialog
                open={regenerateExternalApiKeyOpen}
                onOpenChange={setRegenerateExternalApiKeyOpen}
                organization={currentOrganization}
            />

            <InvalidateExternalApiKeyDialog
                open={invalidateExternalApiKeyOpen}
                onOpenChange={setInvalidateExternalApiKeyOpen}
                organization={currentOrganization}
            />
        </>
    );
}
