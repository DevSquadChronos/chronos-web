import { router, usePoll } from '@inertiajs/react';
import { RefreshCw } from 'lucide-react';
import { useEffect, useRef, useState } from 'react';
import { toast } from 'sonner';
import { Button } from '@/components/ui/button';
import { formatJiraSyncedAgo } from '@/lib/jira-sync';
import { sync } from '@/routes/projects/jira';
import type { JiraSyncStatus, ProjectJira } from '@/types/tasks';

const POLL_INTERVAL_MS = 2000;
const SYNC_FAILED_MESSAGE =
    'Jira sync failed. Ask an administrator to check the Jira integration.';

type SyncButtonProps = {
    readonly organization: { readonly slug: string };
    readonly project: { readonly id: number };
    readonly syncStatus: JiraSyncStatus;
};

export function JiraSyncButton({
    organization,
    project,
    syncStatus,
}: SyncButtonProps) {
    const [posting, setPosting] = useState(false);
    const previousStatus = useRef(syncStatus);
    const isRunning = syncStatus === 'running';

    const { start, stop } = usePoll(
        POLL_INTERVAL_MS,
        { only: ['jira'] },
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
        const previous = previousStatus.current;

        previousStatus.current = syncStatus;

        if (previous !== 'running') {
            return;
        }

        if (syncStatus === 'completed') {
            toast.success('Jira tasks synced.');
            router.reload({
                only: ['jira', 'jiraTasks'],
                reset: ['jiraTasks'],
            });
        }

        if (syncStatus === 'failed') {
            toast.error(SYNC_FAILED_MESSAGE);
        }
    }, [syncStatus]);

    function syncNow() {
        router.post(
            sync.url({ organization: organization.slug, project: project.id }),
            {},
            {
                preserveScroll: true,
                onStart: () => setPosting(true),
                onFinish: () => setPosting(false),
            },
        );
    }

    const syncing = isRunning || posting;

    return (
        <Button
            type="button"
            variant="outline"
            size="sm"
            disabled={syncing}
            onClick={syncNow}
        >
            <RefreshCw className={syncing ? 'animate-spin' : undefined} />
            {syncing ? 'Syncing…' : 'Sync Jira tasks'}
        </Button>
    );
}

type SyncLineProps = {
    readonly jira: Pick<ProjectJira, 'syncStatus' | 'lastSyncedAt'>;
};

export function JiraSyncLine({ jira }: SyncLineProps) {
    let label = 'Jira not synced yet';

    if (jira.syncStatus === 'running') {
        label = 'Syncing Jira…';
    } else if (jira.lastSyncedAt !== null) {
        label = `Jira synced ${formatJiraSyncedAgo(jira.lastSyncedAt)}`;
    }

    return <p className="px-4 text-xs text-muted-foreground">{label}</p>;
}
