import { Head, Link, usePage } from '@inertiajs/react';
import { ChevronRight } from 'lucide-react';
import { useState } from 'react';
import ConnectJiraSheet from '@/components/organization-settings/connect-jira-sheet';
import IntegrationCard from '@/components/organization-settings/integration-card';
import { Button } from '@/components/ui/button';
import { integrations } from '@/lib/integrations';
import { show as jiraIntegration } from '@/routes/integrations/jira';
import type { Organization } from '@/types';

type Props = {
    readonly jiraConnected: boolean;
};

type PageProps = {
    organizations: Organization[];
    currentOrganizationId: number | null;
};

export default function Integrations({ jiraConnected }: Props) {
    const { organizations, currentOrganizationId } = usePage<PageProps>().props;
    const [connectJiraOpen, setConnectJiraOpen] = useState(false);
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

    return (
        <>
            <Head title="Integrations" />

            <div className="flex flex-col gap-4">
                <div className="space-y-0.5">
                    <h2 className="text-base font-medium">Integrations</h2>
                    <p className="text-sm text-muted-foreground">
                        Connect the tools your team works in.
                    </p>
                </div>

                <div className="grid gap-4 @min-[640px]:grid-cols-2 @min-[1024px]:grid-cols-3">
                    {integrations.map((integration) => (
                        <IntegrationCard
                            key={integration.id}
                            integration={integration}
                            connected={
                                integration.id === 'jira' && jiraConnected
                            }
                            action={
                                integration.id === 'jira' ? jiraAction : null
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
        </>
    );
}
