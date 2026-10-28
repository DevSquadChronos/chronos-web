import { KeyboardIcon, MouseIcon } from 'lucide-react';
import {
    Tooltip,
    TooltipContent,
    TooltipTrigger,
} from '@/components/ui/tooltip';
import { cn } from '@/lib/utils';

const KINDS = {
    keyboard: {
        icon: KeyboardIcon,
        unit: 'keystrokes',
        fill: 'bg-indigo-500 dark:bg-indigo-400',
    },
    mouse: {
        icon: MouseIcon,
        unit: 'mouse movements',
        fill: 'bg-sky-500 dark:bg-sky-400',
    },
} as const;

export function activityLabel(
    kind: keyof typeof KINDS,
    count: number | null,
    durationSeconds: number,
): string {
    if (count === null) {
        return 'No activity data';
    }

    const minutes = Math.max(durationSeconds / 60, 1);

    return `${Math.round(count / minutes)} ${KINDS[kind].unit} / min`;
}

type Props = Readonly<{
    kind: keyof typeof KINDS;
    count: number | null;
    peak: number | null;
    durationSeconds: number;
    showLabel?: boolean;
}>;

export default function ActivityBar({
    kind,
    count,
    peak,
    durationSeconds,
    showLabel = false,
}: Props) {
    const { icon: Icon, fill } = KINDS[kind];
    const label = activityLabel(kind, count, durationSeconds);
    const width = count !== null && peak ? (count / peak) * 100 : 0;

    return (
        <div className="flex min-w-0 items-center gap-2">
            <Tooltip>
                <TooltipTrigger asChild>
                    <span
                        tabIndex={0}
                        aria-label={label}
                        className="flex min-w-0 flex-1 cursor-default items-center gap-2 rounded-sm text-muted-foreground outline-offset-2"
                    >
                        <Icon className="size-4 shrink-0" />
                        <span className="h-2 min-w-0 flex-1 overflow-hidden rounded-full bg-slate-200 dark:bg-slate-700">
                            <span
                                className={cn(
                                    'block h-full rounded-full',
                                    fill,
                                )}
                                style={{ width: `${Math.min(width, 100)}%` }}
                            />
                        </span>
                    </span>
                </TooltipTrigger>
                <TooltipContent>{label}</TooltipContent>
            </Tooltip>

            {showLabel && (
                <span className="text-sm whitespace-nowrap text-muted-foreground tabular-nums">
                    {label}
                </span>
            )}
        </div>
    );
}
