import { Clock } from 'lucide-react';
import { formatDuration } from '@/lib/time-entries';
import { cn } from '@/lib/utils';

type Props = {
    readonly seconds: number;
    readonly className?: string;
};

export default function TrackedTime({ seconds, className }: Props) {
    return (
        <span
            className={cn(
                'inline-flex shrink-0 items-center gap-1 text-xs whitespace-nowrap text-muted-foreground tabular-nums',
                className,
            )}
            title="Time tracked in Chronos by all members"
        >
            <Clock aria-hidden="true" className="size-3" />
            {formatDuration(seconds)}
        </span>
    );
}
