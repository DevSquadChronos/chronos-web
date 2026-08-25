import { ExternalLink, Plug } from 'lucide-react';
import { useState } from 'react';
import DisconnectJiraDialog from '@/components/projects/disconnect-jira-dialog';
import JiraApiTokenForm from '@/components/projects/jira-api-token-form';
import { Badge } from '@/components/ui/badge';
import { Button } from '@/components/ui/button';
import { Card, CardContent, CardHeader, CardTitle } from '@/components/ui/card';
import type { JiraConnection } from '@/types/jira';

type Props = {
    readonly organization: { slug: string };
    readonly project: { id: number };
    readonly jira: JiraConnection;
    readonly canManage: boolean;
};

export default function JiraConnectionCard({
    organization,
    project,
    jira,
    canManage,
}: Props) {
    const isConnected = jira.status === 'connected';
    const [disconnecting, setDisconnecting] = useState(false);

    return (
        <Card>
            <CardHeader className="flex items-center justify-between gap-2">
                <CardTitle className="flex items-center gap-2">
                    <Plug className="size-4" />
                    Jira
                </CardTitle>

                <Badge variant={isConnected ? 'primary-soft' : 'secondary'}>
                    {isConnected ? 'Connected' : 'Not connected'}
                </Badge>
            </CardHeader>

            <CardContent className="grid gap-6">
                {isConnected && jira.linkedProject ? (
                    <div className="text-sm">
                        <p className="font-medium">
                            {jira.linkedProject.name}{' '}
                            <span className="text-muted-foreground">
                                ({jira.linkedProject.key})
                            </span>
                        </p>
                        {jira.siteUrl && (
                            <a
                                href={jira.siteUrl}
                                target="_blank"
                                rel="noreferrer"
                                className="mt-0.5 inline-flex items-center gap-1 text-muted-foreground hover:text-foreground"
                            >
                                {jira.siteHost}
                                <ExternalLink className="size-3" />
                            </a>
                        )}
                    </div>
                ) : (
                    <p className="text-sm text-muted-foreground">
                        Connect a Jira project to bring existing work into this
                        project.
                    </p>
                )}

                {canManage && (
                    <JiraApiTokenForm
                        organization={organization}
                        project={project}
                        jira={jira}
                    />
                )}

                {canManage && isConnected && jira.linkedProject && (
                    <div className="grid gap-2 border-t pt-6">
                        <Button
                            type="button"
                            variant="destructive-soft"
                            className="w-fit"
                            onClick={() => setDisconnecting(true)}
                        >
                            Disconnect Jira
                        </Button>
                        <p className="text-xs text-muted-foreground">
                            Stops syncing with {jira.linkedProject.key}. Tasks
                            already imported stay in this project.
                        </p>

                        <DisconnectJiraDialog
                            open={disconnecting}
                            onOpenChange={setDisconnecting}
                            organization={organization}
                            project={project}
                            jiraProjectKey={jira.linkedProject.key}
                        />
                    </div>
                )}
            </CardContent>
        </Card>
    );
}
