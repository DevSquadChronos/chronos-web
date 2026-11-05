import { Badge } from '@/components/ui/badge';
import { formatPending } from '@/lib/reports';
import type { SyncStatus } from '@/types/reports';

const BADGE_CLASSES =
    'h-5 rounded-sm px-1.5 text-xs/4 font-bold tracking-[0.08em] uppercase';

type Props = {
    readonly status: SyncStatus;
    readonly pendingSeconds: number;
};

export default function SyncStatusBadge({ status, pendingSeconds }: Props) {
    switch (status) {
        case 'pending':
            return (
                <Badge variant="amber" className={BADGE_CLASSES}>
                    {formatPending(pendingSeconds)}
                </Badge>
            );
        case 'not-synced':
            return (
                <Badge variant="neutral" className={BADGE_CLASSES}>
                    Not synced
                </Badge>
            );
        case 'synced':
            return (
                <Badge variant="green" className={BADGE_CLASSES}>
                    Synced
                </Badge>
            );
    }
}
