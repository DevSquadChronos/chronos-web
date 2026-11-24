import { Head, Link, router, usePage } from '@inertiajs/react';
import { ChevronRight } from 'lucide-react';
import { useState } from 'react';
import { useTranslation } from 'react-i18next';
import ConnectJiraSheet from '@/components/organization-settings/connect-jira-sheet';
import DisconnectGoogleCalendarDialog from '@/components/organization-settings/disconnect-google-calendar-dialog';
import ExternalApiKeyDialog from '@/components/organization-settings/external-api-key-dialog';
import IntegrationCard from '@/components/organization-settings/integration-card';
import InvalidateExternalApiKeyDialog from '@/components/organization-settings/invalidate-external-api-key-dialog';
import RegenerateExternalApiKeyDialog from '@/components/organization-settings/regenerate-external-api-key-dialog';
import { Button } from '@/components/ui/button';
import { Spinner } from '@/components/ui/spinner';
import { useFormat } from '@/lib/format';
import { integrations } from '@/lib/integrations';
import type { Integration } from '@/lib/integrations';
import { store as storeExternalApiKey } from '@/routes/integrations/external-api';
import { connect as connectGoogleCalendar } from '@/routes/integrations/google-calendar';
import { show as jiraIntegration } from '@/routes/integrations/jira';
import type { Organization } from '@/types';

type OrganizationApiKey = {
    readonly connectedAt: string;
    readonly connectedBy: string | null;
    readonly lastUsedAt: string | null;
};

type Props = {
    readonly jiraConnected: boolean;
    readonly googleCalendar: { email: string } | null;
    readonly externalApi: OrganizationApiKey | null;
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

function formatRelativeLastUsed(lastUsedAt: string, locale: string): string {
    const minutes = Math.round(
        (new Date(lastUsedAt).getTime() - Date.now()) / 60_000,
    );
    const relative = new Intl.RelativeTimeFormat(locale, {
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

export default function Integrations({
    jiraConnected,
    googleCalendar,
    externalApi,
}: Props) {
    const { t } = useTranslation();
    const { locale, date } = useFormat();
    const page = usePage<PageProps>();
    const { organizations, currentOrganizationId, can } = page.props;
    const [connectJiraOpen, setConnectJiraOpen] = useState(false);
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

    const jiraAction = jiraConnected ? (
        <Button size="sm" variant="ghost" asChild>
            <Link href={jiraHref}>
                {t('orgSettings.integrations.manage')}
                <ChevronRight />
            </Link>
        </Button>
    ) : (
        <Button
            size="sm"
            variant="outline-neutral"
            onClick={() => setConnectJiraOpen(true)}
        >
            {t('misc.connect')}{' '}
        </Button>
    );

    const googleCalendarAction = googleCalendar ? (
        <Button
            size="sm"
            variant="ghost"
            onClick={() => setDisconnectGoogleCalendarOpen(true)}
        >
            {t('misc.disconnect')}{' '}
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
            {t('misc.connect')}{' '}
        </Button>
    );

    const visibleIntegrations = can.organization.manageIntegrations
        ? integrations
        : integrations.filter(
              (integration) => integration.id === 'google-calendar',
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
                {t('orgSettings.integrations.generateKey')}
            </Button>
        ) : (
            <div className="flex gap-1">
                <Button
                    size="sm"
                    variant="ghost"
                    onClick={() => setRegenerateExternalApiKeyOpen(true)}
                >
                    {t('orgSettings.integrations.regenerateKey')}
                </Button>
                <Button
                    size="sm"
                    variant="ghost"
                    onClick={() => setInvalidateExternalApiKeyOpen(true)}
                >
                    {t('orgSettings.integrations.invalidate')}
                </Button>
            </div>
        );

    function externalApiMeta(externalApi: OrganizationApiKey): string {
        const connectedOn = date(externalApi.connectedAt, {
            dateStyle: 'medium',
        });
        const connectedBy =
            externalApi.connectedBy ??
            t('orgSettings.integrations.formerMember');
        const lastUsed =
            externalApi.lastUsedAt === null
                ? t('orgSettings.integrations.neverUsed')
                : formatRelativeLastUsed(externalApi.lastUsedAt, locale);

        return t('orgSettings.integrations.externalApiMeta', {
            connectedBy,
            connectedOn,
            lastUsed,
        });
    }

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
                            : externalApiMeta(externalApi),
                };
            default:
                return { connected: false, action: null };
        }
    }

    return (
        <>
            <Head title={t('orgSettings.integrations.title')} />

            <div className="flex flex-col gap-4">
                <div className="space-y-0.5">
                    <h2 className="text-base font-medium">
                        {t('orgSettings.integrations.title')}
                    </h2>
                    <p className="text-sm text-muted-foreground">
                        {t('orgSettings.integrations.description')}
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
