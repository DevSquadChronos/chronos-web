import { Head, Link, router, usePage } from '@inertiajs/react';
import { ChevronRight } from 'lucide-react';
import { useState } from 'react';
import ConnectJiraSheet from '@/components/organization-settings/connect-jira-sheet';
import DisconnectGoogleCalendarDialog from '@/components/organization-settings/disconnect-google-calendar-dialog';
import IntegrationCard from '@/components/organization-settings/integration-card';
import { Button } from '@/components/ui/button';
import { integrations } from '@/lib/integrations';
import type { Integration } from '@/lib/integrations';
import { connect as connectGoogleCalendar } from '@/routes/integrations/google-calendar';
import { show as jiraIntegration } from '@/routes/integrations/jira';
import type { Organization } from '@/types';

type Props = {
    readonly jiraConnected: boolean;
    readonly googleCalendar: { email: string } | null;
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

export default function Integrations({ jiraConnected, googleCalendar }: Props) {
    const { organizations, currentOrganizationId, can } =
        usePage<PageProps>().props;
    const [connectJiraOpen, setConnectJiraOpen] = useState(false);
    const [disconnectGoogleCalendarOpen, setDisconnectGoogleCalendarOpen] =
        useState(false);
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

    const googleCalendarAction = googleCalendar ? (
        <Button
            size="sm"
            variant="ghost"
            onClick={() => setDisconnectGoogleCalendarOpen(true)}
        >
            Disconnect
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
            Connect
        </Button>
    );

    const visibleIntegrations = can.organization.manageIntegrations
        ? integrations
        : integrations.filter(
              (integration) => integration.id === 'google-calendar',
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
            default:
                return { connected: false, action: null };
        }
    }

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
        </>
    );
}
