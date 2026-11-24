import { KeyboardIcon, MouseIcon } from 'lucide-react';
import { useTranslation } from 'react-i18next';
import {
    Tooltip,
    TooltipContent,
    TooltipTrigger,
} from '@/components/ui/tooltip';
import { useFormat } from '@/lib/format';
import { cn } from '@/lib/utils';

const KINDS = {
    keyboard: {
        icon: KeyboardIcon,
        rateKey: 'screencasts.activity.keystrokesPerMinute',
        fill: 'bg-series-1',
    },
    mouse: {
        icon: MouseIcon,
        rateKey: 'screencasts.activity.mouseMovementsPerMinute',
        fill: 'bg-series-2',
    },
} as const;

function ratePerMinute(count: number, durationSeconds: number): number {
    const minutes = Math.max(durationSeconds / 60, 1);

    return Math.round(count / minutes);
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
    const { t } = useTranslation();
    const { number } = useFormat();
    const { icon: Icon, fill, rateKey } = KINDS[kind];
    const rate = count === null ? 0 : ratePerMinute(count, durationSeconds);
    const label =
        count === null
            ? t('screencasts.activity.noData')
            : t(rateKey, { count: rate, value: number(rate) });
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
                        <span className="h-1.5 min-w-0 flex-1 overflow-hidden rounded-full bg-muted">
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
