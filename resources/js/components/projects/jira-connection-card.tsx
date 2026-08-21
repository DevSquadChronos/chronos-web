import { ExternalLink, Plug } from 'lucide-react';
import JiraApiTokenForm from '@/components/projects/jira-api-token-form';
import { Badge } from '@/components/ui/badge';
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
            </CardContent>
        </Card>
    );
}
