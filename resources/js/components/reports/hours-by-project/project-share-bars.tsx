import { ChartColumn, Table2 } from 'lucide-react';
import { useState } from 'react';
import { useTranslation } from 'react-i18next';
import {
    HeadRow,
    ROW_BASE_CLASSES,
} from '@/components/reports/hours-by-project/hours-by-project-table';
import { formatDashboardDuration } from '@/lib/dashboard';
import { useFormat } from '@/lib/format';
import { colorForProjectRank } from '@/lib/project-colors';
import { formatPercentage, formatWholeHours } from '@/lib/reports';
import { cn } from '@/lib/utils';
import type { HoursByProjectSlice } from '@/types/reports';

const LONGEST_BAR_PERCENT = 92;

const TABLE_COLUMNS = 'grid-cols-[minmax(0,1.4fr)_minmax(0,1fr)_minmax(0,1fr)]';

type Props = {
    readonly slices: readonly HoursByProjectSlice[];
    readonly meta: string;
};

function Bars({ slices }: { readonly slices: readonly HoursByProjectSlice[] }) {
    const { t } = useTranslation();
    const { locale } = useFormat();
    const longest = Math.max(...slices.map((slice) => slice.seconds), 1);
    const [active, setActive] = useState<string | null>(null);

    return (
        <ul
            className="flex flex-col gap-4"
            onMouseLeave={() => setActive(null)}
        >
            {slices.map((slice, rank) => {
                const barPercent =
                    (slice.seconds / longest) * LONGEST_BAR_PERCENT;
                const isActive = active === slice.key;

                return (
                    <li
                        key={slice.key}
                        className={cn(
                            'relative transition-opacity duration-150',
                            active !== null && !isActive && 'opacity-35',
                        )}
                    >
                        {isActive ? (
                            <div
                                role="tooltip"
                                style={{
                                    left: `${Math.min(92, Math.max(8, barPercent))}%`,
                                }}
                                className="pointer-events-none absolute top-0 z-10 flex -translate-x-1/2 -translate-y-[calc(100%+6px)] flex-col gap-0.5 rounded-md bg-foreground px-3 py-1.5 text-xs/4 whitespace-nowrap text-background shadow-lg motion-safe:animate-in motion-safe:duration-150 motion-safe:fade-in-0"
                            >
                                <span className="font-mono opacity-70">
                                    {slice.label}
                                </span>
                                <strong className="font-semibold tabular-nums">
                                    {formatWholeHours(slice.seconds, locale)} ·{' '}
                                    {formatPercentage(slice.percentage, locale)}
                                </strong>
                            </div>
                        ) : null}
                        <button
                            type="button"
                            aria-label={t(
                                '{{label}}: {{duration}}, {{percent}}',
                                {
                                    label: slice.label,
                                    duration: formatDashboardDuration(
                                        slice.seconds,
                                        locale,
                                    ),
                                    percent: formatPercentage(
                                        slice.percentage,
                                        locale,
                                    ),
                                },
                            )}
                            onMouseEnter={() => setActive(slice.key)}
                            onFocus={() => setActive(slice.key)}
                            onBlur={() => setActive(null)}
                            className="flex w-full flex-col gap-2 rounded-sm text-left outline-none focus-visible:ring-2 focus-visible:ring-ring focus-visible:ring-offset-2 focus-visible:ring-offset-card"
                        >
                            <span className="flex items-baseline justify-between gap-3 text-sm/5 font-medium">
                                <span className="min-w-0 truncate text-foreground">
                                    {slice.label}
                                </span>
                                <span className="shrink-0 text-muted-foreground tabular-nums">
                                    {formatWholeHours(slice.seconds, locale)} ·{' '}
                                    {formatPercentage(slice.percentage, locale)}
                                </span>
                            </span>
                            <span
                                aria-hidden="true"
                                className="block h-1.5 overflow-hidden rounded-full bg-muted"
                            >
                                <span
                                    className={cn(
                                        'block h-full rounded-full',
                                        colorForProjectRank(slice.key, rank),
                                    )}
                                    style={{ width: `${barPercent}%` }}
                                />
                            </span>
                        </button>
                    </li>
                );
            })}
        </ul>
    );
}

function AsTable({
    slices,
}: {
    readonly slices: readonly HoursByProjectSlice[];
}) {
    const { t } = useTranslation();
    const { locale } = useFormat();

    return (
        <table
            aria-label={t('Share of tracked time')}
            className="block overflow-hidden rounded-xl border border-divider"
        >
            <thead className="block">
                <HeadRow
                    columns={TABLE_COLUMNS}
                    hasToggle={false}
                    labels={[
                        { label: t('Project') },
                        { label: t('Tracked'), end: true },
                        { label: t('Share'), end: true },
                    ]}
                />
            </thead>
            <tbody className="block">
                {slices.map((slice) => (
                    <tr
                        key={slice.key}
                        className={cn(
                            ROW_BASE_CLASSES,
                            TABLE_COLUMNS,
                            'min-h-11 py-1.5 text-[13px]/[18px] font-medium text-body not-last:border-b not-last:border-divider',
                        )}
                    >
                        <td className="min-w-0 truncate">{slice.label}</td>
                        <td className="text-right whitespace-nowrap">
                            {formatDashboardDuration(slice.seconds, locale)}
                        </td>
                        <td className="text-right whitespace-nowrap">
                            {formatPercentage(slice.percentage, locale)}
                        </td>
                    </tr>
                ))}
            </tbody>
        </table>
    );
}

export default function ProjectShareBars({ slices, meta }: Props) {
    const { t } = useTranslation();
    const [asTable, setAsTable] = useState(false);
    const ToggleIcon = asTable ? ChartColumn : Table2;

    return (
        <section
            aria-labelledby="hours-by-project-chart"
            className="flex flex-col gap-4 rounded-2xl border border-border bg-card p-6"
        >
            <header className="flex items-start gap-3">
                <div className="flex min-w-0 flex-col gap-0.5">
                    <h3
                        id="hours-by-project-chart"
                        className="text-base/6 font-bold text-foreground"
                    >
                        {t('Share of tracked time')}
                    </h3>
                    <p className="text-[13px]/[18px] font-medium text-muted-foreground">
                        {meta}
                    </p>
                </div>
                <button
                    type="button"
                    aria-pressed={asTable}
                    aria-label={
                        asTable ? t('Show as chart') : t('Show as table')
                    }
                    onClick={() => setAsTable((current) => !current)}
                    className="ml-auto flex size-[30px] shrink-0 items-center justify-center rounded-full text-body transition-colors hover:bg-muted focus-visible:ring-2 focus-visible:ring-ring focus-visible:outline-none"
                >
                    <ToggleIcon className="size-4" aria-hidden="true" />
                </button>
            </header>

            {asTable ? <AsTable slices={slices} /> : <Bars slices={slices} />}
        </section>
    );
}
