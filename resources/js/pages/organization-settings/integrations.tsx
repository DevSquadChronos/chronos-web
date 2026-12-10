import { Head, Link, router, usePage } from '@inertiajs/react';
import type { TFunction } from 'i18next';
import { ChevronRight } from 'lucide-react';
import { useState } from 'react';
import { useTranslation } from 'react-i18next';
import ConnectJiraSheet from '@/components/organization-settings/connect-jira-sheet';
import ConnectTimeDoctorSheet from '@/components/organization-settings/connect-time-doctor-sheet';
import type { TimeDoctorCompanyOption } from '@/components/organization-settings/connect-time-doctor-sheet';
import DisconnectGoogleCalendarDialog from '@/components/organization-settings/disconnect-google-calendar-dialog';
import ExternalApiKeyDialog from '@/components/organization-settings/external-api-key-dialog';
import IntegrationCard from '@/components/organization-settings/integration-card';
import InvalidateExternalApiKeyDialog from '@/components/organization-settings/invalidate-external-api-key-dialog';
import RegenerateExternalApiKeyDialog from '@/components/organization-settings/regenerate-external-api-key-dialog';
import { Button } from '@/components/ui/button';
import { Spinner } from '@/components/ui/spinner';
import { useFormat } from '@/lib/format';
import {
    formatIntegrationDate,
    formatLastUsed,
    integrations,
} from '@/lib/integrations';
import type { Integration } from '@/lib/integrations';
import { store as storeExternalApiKey } from '@/routes/integrations/external-api';
import { connect as connectGoogleCalendar } from '@/routes/integrations/google-calendar';
import { show as jiraIntegration } from '@/routes/integrations/jira';
import { show as mcpIntegration } from '@/routes/integrations/mcp';
import { show as timeDoctorIntegration } from '@/routes/integrations/time-doctor';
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
    readonly googleCalendar: { email: string } | null;
    readonly externalApi: OrganizationApiKey | null;
    readonly mcpConnected: boolean;
    readonly timeDoctor: TimeDoctorConnection | null;
    readonly timeDoctorCompanies: readonly TimeDoctorCompanyOption[] | null;
};

type PageProps = {
    organizations: Organization[];
    currentOrganizationId: number | null;
    can: {
        organization: {
            manageIntegrations: boolean;
        };
    };
};

function externalApiMeta(
    externalApi: OrganizationApiKey,
    t: TFunction,
    locale: string,
): string {
    const connectedOn = formatIntegrationDate(externalApi.connectedAt, locale);
    const connectedBy = externalApi.connectedBy ?? t('a former member');
    const lastUsed =
        externalApi.lastUsedAt === null
            ? t('never')
            : formatLastUsed(externalApi.lastUsedAt, locale);

    return t(
        'Connected by {{connectedBy}} on {{connectedOn}} · Last used {{lastUsed}}',
        {
            connectedBy,
            connectedOn,
            lastUsed,
        },
    );
}

function timeDoctorMeta(
    timeDoctor: TimeDoctorConnection,
    t: TFunction,
    locale: string,
): string {
    const connectedBy = timeDoctor.connectedBy ?? t('a former member');

    if (timeDoctor.connectedAt === null) {
        return t('Connected to {{companyName}} by {{connectedBy}}', {
            companyName: timeDoctor.companyName,
            connectedBy,
        });
    }

    return t(
        'Connected to {{companyName}} by {{connectedBy}} on {{connectedOn}}',
        {
            companyName: timeDoctor.companyName,
            connectedBy,
            connectedOn: formatIntegrationDate(timeDoctor.connectedAt, locale),
        },
    );
}

export default function Integrations({
    jiraConnected,
    googleCalendar,
    externalApi,
    mcpConnected,
    timeDoctor,
    timeDoctorCompanies,
}: Props) {
    const { t } = useTranslation();
    const { locale } = useFormat();
    const page = usePage<PageProps>();
    const { organizations, currentOrganizationId, can } = page.props;
    const [connectJiraOpen, setConnectJiraOpen] = useState(false);
    const [connectTimeDoctorOpen, setConnectTimeDoctorOpen] = useState(
        timeDoctorCompanies !== null,
    );
    const [disconnectGoogleCalendarOpen, setDisconnectGoogleCalendarOpen] =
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

    const timeDoctorHref = timeDoctorIntegration({
        organization: currentOrganization.slug,
    });
    const mcpHref = mcpIntegration({
        organization: currentOrganization.slug,
    });

    const jiraAction = jiraConnected ? (
        <Button size="sm" variant="ghost" asChild>
            <Link href={jiraHref}>
                {t('Manage')}
                <ChevronRight />
            </Link>
        </Button>
    ) : (
        <Button
            size="sm"
            variant="outline-neutral"
            onClick={() => setConnectJiraOpen(true)}
        >
            {t('Connect')}
        </Button>
    );

    const googleCalendarAction = googleCalendar ? (
        <Button
            size="sm"
            variant="ghost"
            onClick={() => setDisconnectGoogleCalendarOpen(true)}
        >
            {t('Disconnect')}
        </Button>
    ) : (
        <Button
            size="sm"
            variant="outline-neutral"
            onClick={() =>
                router.post(
                    connectGoogleCalendar.url({
                        organization: currentOrganization.slug,
                    }),
                )
            }
        >
            {t('Connect')}
        </Button>
    );

    const visibleIntegrations = can.organization.manageIntegrations
        ? integrations
        : integrations.filter(
              (integration) =>
                  integration.id === 'google-calendar' ||
                  integration.id === 'ai-assistants',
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
                {t('Generate key')}
            </Button>
        ) : (
            <div className="flex gap-1">
                <Button
                    size="sm"
                    variant="ghost"
                    onClick={() => setRegenerateExternalApiKeyOpen(true)}
                >
                    {t('Regenerate key')}
                </Button>
                <Button
                    size="sm"
                    variant="ghost"
                    onClick={() => setInvalidateExternalApiKeyOpen(true)}
                >
                    {t('Invalidate')}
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
                {t('Connect')}
            </Button>
        ) : (
            <Button size="sm" variant="ghost" asChild>
                <Link href={timeDoctorHref}>
                    {t('Manage')}
                    <ChevronRight />
                </Link>
            </Button>
        );

    function cardState(integration: Integration) {
        switch (integration.id) {
            case 'jira':
                return { connected: jiraConnected, action: jiraAction };
            case 'google-calendar':
                return {
                    connected: googleCalendar !== null,
                    account: googleCalendar?.email,
                    action: googleCalendarAction,
                };
            case 'external-api':
                return {
                    connected: externalApi !== null,
                    action: externalApiAction,
                    meta:
                        externalApi === null
                            ? null
                            : externalApiMeta(externalApi, t, locale),
                };
            case 'ai-assistants':
                return {
                    connected: mcpConnected,
                    action: (
                        <Button size="sm" variant="ghost" asChild>
                            <Link href={mcpHref}>
                                {t('Manage')}
                                <ChevronRight />
                            </Link>
                        </Button>
                    ),
                };
            case 'time-doctor':
                return {
                    connected: timeDoctor !== null,
                    action: timeDoctorAction,
                    meta:
                        timeDoctor === null
                            ? null
                            : timeDoctorMeta(timeDoctor, t, locale),
                };
            default:
                return { connected: false, action: null };
        }
    }

    return (
        <>
            <Head title={t('Integrations')} />

            <div className="flex flex-col gap-4">
                <div className="space-y-0.5">
                    <h2 className="text-base font-medium">
                        {t('Integrations')}
                    </h2>
                    <p className="text-sm text-muted-foreground">
                        {t('Connect the tools your team works in.')}
                    </p>
                </div>

                <div className="grid gap-4 @min-[640px]:grid-cols-2 @min-[1024px]:grid-cols-3">
                    {visibleIntegrations.map((integration) => (
                        <IntegrationCard
                            key={integration.id}
                            integration={integration}
                            {...cardState(integration)}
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

            <DisconnectGoogleCalendarDialog
                open={disconnectGoogleCalendarOpen}
                onOpenChange={setDisconnectGoogleCalendarOpen}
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
