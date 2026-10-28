import { RefreshCw } from 'lucide-react';
import { Badge } from '@/components/ui/badge';
import { Button } from '@/components/ui/button';
import { Card, CardContent, CardHeader, CardTitle } from '@/components/ui/card';
import { Skeleton } from '@/components/ui/skeleton';
import type { JiraConnectionProps, JiraProjectRow } from '@/types/jira';

type Props = {
    readonly jira: JiraConnectionProps;
    readonly projects: JiraProjectRow[];
    readonly syncing: boolean;
    readonly onSync: () => void;
};

const SKELETON_ROWS = ['first', 'second', 'third'];

export default function JiraProjectsList({
    jira,
    projects,
    syncing,
    onSync,
}: Props) {
    const firstSyncRunning =
        jira.syncStatus === 'running' && jira.lastSyncedAt === null;

    return (
        <Card>
            <CardHeader className="flex items-center gap-2">
                <CardTitle className="text-base">Jira projects</CardTitle>
                <span className="text-sm text-muted-foreground">
                    {projects.length}
                </span>
            </CardHeader>

            <CardContent>
                {firstSyncRunning && (
                    <ul className="flex flex-col gap-3" aria-busy>
                        {SKELETON_ROWS.map((row) => (
                            <li key={row}>
                                <Skeleton className="h-10 w-full" />
                            </li>
                        ))}
                    </ul>
                )}

                {!firstSyncRunning && projects.length === 0 && (
                    <div className="flex flex-col items-center gap-3 py-8 text-center">
                        <div className="space-y-1">
                            <h2 className="font-medium">
                                No Jira projects yet
                            </h2>
                            <p className="max-w-md text-sm text-pretty text-muted-foreground">
                                The last sync found no projects on {jira.site}.
                                Check that the connected account can see them,
                                then sync again.
                            </p>
                        </div>
                        <Button
                            type="button"
                            variant="outline-neutral"
                            size="sm"
                            disabled={syncing}
                            onClick={onSync}
                        >
                            <RefreshCw />
                            {syncing ? 'Syncing…' : 'Sync now'}
                        </Button>
                    </div>
                )}

                {!firstSyncRunning && projects.length > 0 && (
                    <ul className="divide-y">
                        {projects.map((project) => (
                            <li
                                key={project.id}
                                className="flex flex-wrap items-center gap-2 py-3 first:pt-0 last:pb-0"
                            >
                                <span className="font-medium break-words">
                                    {project.name}
                                </span>
                                <span className="text-sm text-muted-foreground">
                                    {project.key}
                                </span>
                                <span className="ml-auto flex items-center gap-2">
                                    {project.isNew && (
                                        <Badge variant="primary">New</Badge>
                                    )}
                                    <Badge variant="neutral">Unlinked</Badge>
                                </span>
                            </li>
                        ))}
                    </ul>
                )}
            </CardContent>
        </Card>
    );
}
