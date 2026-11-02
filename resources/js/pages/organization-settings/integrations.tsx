import { Head, Link, router, usePage } from '@inertiajs/react';
import { ChevronRight } from 'lucide-react';
import { useState } from 'react';
import type { ReactNode } from 'react';
import ConnectJiraSheet from '@/components/organization-settings/connect-jira-sheet';
import DisconnectSpartaDialog from '@/components/organization-settings/disconnect-sparta-dialog';
import IntegrationCard from '@/components/organization-settings/integration-card';
import RegenerateSpartaKeyDialog from '@/components/organization-settings/regenerate-sparta-key-dialog';
import SpartaApiKeyDialog from '@/components/organization-settings/sparta-api-key-dialog';
import { Button } from '@/components/ui/button';
import { Spinner } from '@/components/ui/spinner';
import { integrations } from '@/lib/integrations';
import type { IntegrationId } from '@/lib/integrations';
import { show as jiraIntegration } from '@/routes/integrations/jira';
import { store as connectSparta } from '@/routes/integrations/sparta';
import type { Organization } from '@/types';

type SpartaConnection = {
    readonly connectedAt: string;
    readonly connectedBy: string | null;
    readonly lastUsedAt: string | null;
};

type Props = {
    readonly jiraConnected: boolean;
    readonly sparta: SpartaConnection | null;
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

function spartaMeta(sparta: SpartaConnection): string {
    const connectedOn = dateFormat.format(new Date(sparta.connectedAt));
    const connectedBy = sparta.connectedBy ?? 'a former member';

    return `Connected by ${connectedBy} on ${connectedOn} · Last used ${formatLastUsed(sparta.lastUsedAt)}`;
}

export default function Integrations({ jiraConnected, sparta }: Props) {
    const page = usePage<PageProps>();
    const { organizations, currentOrganizationId } = page.props;
    const [connectJiraOpen, setConnectJiraOpen] = useState(false);
    const [dismissedSpartaApiKey, setDismissedSpartaApiKey] = useState<
        string | null
    >(null);
    const [regenerateSpartaOpen, setRegenerateSpartaOpen] = useState(false);
    const [disconnectSpartaOpen, setDisconnectSpartaOpen] = useState(false);
    const [generatingSpartaKey, setGeneratingSpartaKey] = useState(false);
    const flashedSpartaApiKey =
        typeof page.flash.spartaApiKey === 'string'
            ? page.flash.spartaApiKey
            : null;
    const spartaApiKey =
        flashedSpartaApiKey === dismissedSpartaApiKey
            ? null
            : flashedSpartaApiKey;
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

    const generateSpartaKey = () =>
        router.visit(
            connectSparta({ organization: currentOrganization.slug }),
            {
                preserveScroll: true,
                onStart: () => setGeneratingSpartaKey(true),
                onFinish: () => setGeneratingSpartaKey(false),
            },
        );

    const spartaAction =
        sparta === null ? (
            <Button
                size="sm"
                variant="outline-neutral"
                disabled={generatingSpartaKey}
                onClick={generateSpartaKey}
            >
                {generatingSpartaKey && <Spinner />}
                Generate key
            </Button>
        ) : (
            <div className="flex gap-1">
                <Button
                    size="sm"
                    variant="ghost"
                    onClick={() => setRegenerateSpartaOpen(true)}
                >
                    Regenerate key
                </Button>
                <Button
                    size="sm"
                    variant="ghost"
                    onClick={() => setDisconnectSpartaOpen(true)}
                >
                    Invalidate
                </Button>
            </div>
        );

    const connectedById: Partial<Record<IntegrationId, boolean>> = {
        jira: jiraConnected,
        sparta: sparta !== null,
    };

    const actionById: Partial<Record<IntegrationId, ReactNode>> = {
        jira: jiraAction,
        sparta: spartaAction,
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
                            meta={
                                integration.id === 'sparta' && sparta !== null
                                    ? spartaMeta(sparta)
                                    : null
                            }
                        />
                    ))}
                </div>
            </div>

            <ConnectJiraSheet
                open={connectJiraOpen}
                onOpenChange={setConnectJiraOpen}
                organization={currentOrganization}
            />

            <SpartaApiKeyDialog
                apiKey={spartaApiKey}
                onClose={() => setDismissedSpartaApiKey(spartaApiKey)}
            />

            <RegenerateSpartaKeyDialog
                open={regenerateSpartaOpen}
                onOpenChange={setRegenerateSpartaOpen}
                organization={currentOrganization}
            />

            <DisconnectSpartaDialog
                open={disconnectSpartaOpen}
                onOpenChange={setDisconnectSpartaOpen}
                organization={currentOrganization}
            />
        </>
    );
}
