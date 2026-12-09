import { router, usePoll } from '@inertiajs/react';
import { RefreshCw } from 'lucide-react';
import { useEffect, useRef, useState } from 'react';
import { useTranslation } from 'react-i18next';
import { toast } from 'sonner';
import { Button } from '@/components/ui/button';
import { useFormat } from '@/lib/format';
import { formatJiraSyncedAgo } from '@/lib/jira-sync';
import { sync } from '@/routes/projects/jira';
import type { JiraSyncStatus } from '@/types/jira';
import type { ProjectJiraSync } from '@/types/tasks';

const POLL_INTERVAL_MS = 2000;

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
    const { t } = useTranslation();
    const [posting, setPosting] = useState(false);
    const previousStatus = useRef(syncStatus);
    const isRunning = syncStatus === 'running';

    const { start, stop } = usePoll(
        POLL_INTERVAL_MS,
        { only: ['jiraSync'] },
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
            toast.success(t('Jira tasks synced.'));
            router.reload({
                only: ['jira', 'jiraTasks'],
                reset: ['jiraTasks'],
            });
        }

        if (syncStatus === 'failed') {
            toast.error(
                t(
                    'Jira sync failed. Ask an administrator to check the Jira integration.',
                ),
            );
        }
    }, [syncStatus, t]);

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
            {syncing ? t('Syncing…') : t('Sync Jira tasks')}
        </Button>
    );
}

type SyncLineProps = {
    readonly jiraSync: ProjectJiraSync;
};

export function JiraSyncLine({ jiraSync }: SyncLineProps) {
    const { t } = useTranslation();
    const { locale } = useFormat();
    let label = t('Jira not synced yet');

    if (jiraSync.syncStatus === 'running') {
        label = t('Syncing Jira…');
    } else if (jiraSync.lastSyncedAt !== null) {
        const ago = formatJiraSyncedAgo(jiraSync.lastSyncedAt, locale);

        label =
            ago === null
                ? t('Jira synced just now')
                : t('Jira synced {{ago}}', { ago });
    }

    return <p className="px-4 text-xs text-muted-foreground">{label}</p>;
}
