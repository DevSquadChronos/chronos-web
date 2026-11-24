import { Deferred } from '@inertiajs/react';
import { GitBranch } from 'lucide-react';
import { useTranslation } from 'react-i18next';
import PaginationFooter from '@/components/pagination-footer';
import { Badge } from '@/components/ui/badge';
import { Skeleton } from '@/components/ui/skeleton';
import {
    Table,
    TableBody,
    TableCell,
    TableEmpty,
    TableHead,
    TableHeader,
    TableRow,
} from '@/components/ui/table';
import { useFormat } from '@/lib/format';
import { formatOccurredAt } from '@/lib/usb-devices';
import type { GitRemoteEvent } from '@/types/members';
import type { Paginator } from '@/types/pagination';

type Props = {
    readonly events: Paginator<GitRemoteEvent> | undefined;
};

const ACTION_BADGE_VARIANTS = {
    added: 'green',
    changed: 'amber',
    removed: 'red',
} as const satisfies Record<GitRemoteEvent['action'], string>;

function GitRemotesSkeleton() {
    return (
        <div className="space-y-3 p-5">
            {[0, 1, 2].map((row) => (
                <div key={row} className="flex items-center gap-4">
                    <Skeleton className="size-9 rounded-full" />
                    <div className="flex-1 space-y-2">
                        <Skeleton className="h-4 w-1/3" />
                        <Skeleton className="h-3 w-1/2" />
                    </div>
                    <Skeleton className="h-5 w-20" />
                </div>
            ))}
        </div>
    );
}

export default function GitRemotesTab({ events }: Props) {
    const { t } = useTranslation();
    const { locale } = useFormat();
    const gitActionLabels = {
        added: t('members.gitActions.added'),
        changed: t('members.gitActions.changed'),
        removed: t('members.gitActions.removed'),
    };

    return (
        <Deferred data="gitRemoteEvents" fallback={<GitRemotesSkeleton />}>
            {events && (
                <Table
                    footer={
                        <PaginationFooter
                            paginator={events}
                            only={['gitRemoteEvents']}
                        />
                    }
                >
                    <TableHeader>
                        <TableRow>
                            <TableHead>
                                {t('members.table.repository')}
                            </TableHead>
                            <TableHead>{t('members.table.remote')}</TableHead>
                            <TableHead>{t('members.table.action')}</TableHead>
                            <TableHead>{t('members.table.url')}</TableHead>
                            <TableHead>{t('members.table.when')}</TableHead>
                        </TableRow>
                    </TableHeader>
                    <TableBody>
                        {events.data.length === 0 ? (
                            <TableEmpty colSpan={5}>
                                {t('members.table.emptyGitRemotes')}
                            </TableEmpty>
                        ) : (
                            events.data.map((event) => (
                                <TableRow key={event.id}>
                                    <TableCell>
                                        <div className="flex items-center gap-3">
                                            <div className="flex size-9 shrink-0 items-center justify-center rounded-full bg-muted text-muted-foreground">
                                                <GitBranch className="size-4" />
                                            </div>
                                            <div className="min-w-0">
                                                <p className="text-sm font-medium">
                                                    {event.repositoryName}
                                                </p>
                                                <p
                                                    className="max-w-64 truncate text-sm text-muted-foreground"
                                                    title={event.repositoryPath}
                                                >
                                                    {event.repositoryPath}
                                                </p>
                                            </div>
                                        </div>
                                    </TableCell>
                                    <TableCell className="text-sm">
                                        {event.remoteName}
                                    </TableCell>
                                    <TableCell>
                                        <Badge
                                            variant={
                                                ACTION_BADGE_VARIANTS[
                                                    event.action
                                                ]
                                            }
                                        >
                                            {gitActionLabels[event.action]}
                                        </Badge>
                                    </TableCell>
                                    <TableCell className="font-mono text-sm break-all">
                                        {event.previousUrl !== null && (
                                            <p className="text-muted-foreground line-through">
                                                {event.previousUrl}
                                            </p>
                                        )}
                                        <p>
                                            {event.previousUrl !== null && '→ '}
                                            {event.url}
                                        </p>
                                    </TableCell>
                                    <TableCell className="text-sm whitespace-nowrap">
                                        {formatOccurredAt(
                                            event.occurredAt,
                                            locale,
                                        )}
                                    </TableCell>
                                </TableRow>
                            ))
                        )}
                    </TableBody>
                </Table>
            )}
        </Deferred>
    );
}
