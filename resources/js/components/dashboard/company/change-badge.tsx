import { ArrowDown, ArrowRight, ArrowUp } from 'lucide-react';
import { useTranslation } from 'react-i18next';
import { useFormat } from '@/lib/format';
import type { MetricChange } from '@/types/company-dashboard';

type Props = {
    readonly change: MetricChange;
    readonly unit: '%' | 'pt' | 'm';
};

const ICONS = { up: ArrowUp, down: ArrowDown, flat: ArrowRight } as const;

const DIRECTION_LABEL_KEYS = {
    up: 'dashboard.change.up',
    down: 'dashboard.change.down',
    flat: 'dashboard.change.flat',
} as const;

export default function ChangeBadge({ change, unit }: Props) {
    const { t } = useTranslation();
    const { number } = useFormat();

    if (change === null) {
        return null;
    }

    const Icon = ICONS[change.direction];
    const value =
        unit === 'm'
            ? Math.round(change.value)
            : Math.round(change.value * 10) / 10;
    const formattedByUnit = {
        pt: t('dashboard.change.points', { value: number(value) }),
        m: t('dashboard.change.minutes', { value: number(value) }),
        '%': `${number(value)}%`,
    };
    const formatted = formattedByUnit[unit];

    return (
        <span className="inline-flex items-center gap-0.5 rounded-full bg-muted px-1.5 py-0.5 text-[11px]/4 font-semibold text-muted-foreground tabular-nums">
            <Icon className="size-3" aria-hidden="true" />
            <span className="sr-only">
                {t(DIRECTION_LABEL_KEYS[change.direction])}
            </span>
            {formatted}
        </span>
    );
}
