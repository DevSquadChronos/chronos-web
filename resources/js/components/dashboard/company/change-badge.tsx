import { ArrowDown, ArrowRight, ArrowUp } from 'lucide-react';
import type { MetricChange } from '@/types/company-dashboard';

type Props = {
    readonly change: MetricChange;
    readonly unit: '%' | 'pt' | 'm';
};

const ICONS = { up: ArrowUp, down: ArrowDown, flat: ArrowRight } as const;

export default function ChangeBadge({ change, unit }: Props) {
    if (change === null) {
        return null;
    }

    const Icon = ICONS[change.direction];
    const value =
        unit === 'm'
            ? Math.round(change.value)
            : Math.round(change.value * 10) / 10;

    return (
        <span className="inline-flex items-center gap-0.5 rounded-full bg-muted px-1.5 py-0.5 text-[11px]/4 font-semibold text-muted-foreground tabular-nums">
            <Icon className="size-3" aria-hidden="true" />
            <span className="sr-only">
                {change.direction === 'up'
                    ? 'Up'
                    : change.direction === 'down'
                      ? 'Down'
                      : 'No change'}
            </span>
            {value}
            {unit === 'pt' ? ' pt' : unit === 'm' ? 'm' : '%'}
        </span>
    );
}
