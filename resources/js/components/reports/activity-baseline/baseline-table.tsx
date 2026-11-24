import { useTranslation } from 'react-i18next';
import UserAvatar from '@/components/user-avatar';
import {
    AVATAR_INITIALS_CLASSES,
    TABLE_HEAD_BAND_CLASSES,
} from '@/lib/dashboard';
import { useFormat } from '@/lib/format';
import { formatPercentage } from '@/lib/reports';
import { cn } from '@/lib/utils';
import type { BaselineRow } from '@/types/reports';

const IN_RANGE_POINTS = 3;

const ROW_CLASSES =
    'grid min-w-min grid-cols-[minmax(160px,1.6fr)_minmax(100px,1fr)_minmax(72px,0.7fr)_minmax(124px,1fr)_minmax(40px,0.5fr)] items-center gap-x-3 px-4 tabular-nums';

type Props = {
    readonly rows: readonly BaselineRow[];
    readonly roles: Readonly<Record<number, string | null>>;
    readonly selectedId: number | null;
    readonly onSelect: (userId: number) => void;
};

function VsUsualBadge({ vsUsual }: { readonly vsUsual: number | null }) {
    const { t } = useTranslation();
    const { locale } = useFormat();

    if (vsUsual === null) {
        return <span className="text-muted-foreground">–</span>;
    }

    if (Math.abs(vsUsual) <= IN_RANGE_POINTS) {
        return (
            <span className="inline-flex h-6 items-center rounded-md bg-secondary px-2 text-xs font-bold text-muted-foreground">
                {t('reports.baseline.inRange')}
            </span>
        );
    }

    return vsUsual < 0 ? (
        <span className="inline-flex h-6 items-center rounded-md bg-danger-50 px-2 text-xs font-bold text-danger-700 dark:bg-danger-950 dark:text-danger-300">
            {t('reports.baseline.belowUsual', {
                percent: formatPercentage(-vsUsual, locale),
            })}
        </span>
    ) : (
        <span className="inline-flex h-6 items-center rounded-md bg-sky-50 px-2 text-xs font-bold text-sky-700 dark:bg-sky-950 dark:text-sky-300">
            {t('reports.baseline.aboveUsual', {
                percent: formatPercentage(vsUsual, locale),
            })}
        </span>
    );
}

function ActivityCell({ activity }: { readonly activity: number | null }) {
    const { locale } = useFormat();

    if (activity === null) {
        return <span className="text-muted-foreground">–</span>;
    }

    return (
        <span className="flex items-center gap-2">
            <span
                className="h-1.5 w-14 overflow-hidden rounded-full bg-accent"
                aria-hidden="true"
            >
                <span
                    className="block h-full rounded-full bg-tekhelet dark:bg-thistle"
                    style={{ width: `${Math.min(activity, 100)}%` }}
                />
            </span>
            <span className="font-mono text-[13px]">
                {formatPercentage(activity, locale)}
            </span>
        </span>
    );
}

export default function BaselineTable({
    rows,
    roles,
    selectedId,
    onSelect,
}: Props) {
    const { t } = useTranslation();
    const { locale, number } = useFormat();

    return (
        <div className="min-w-0 overflow-hidden rounded-2xl border border-border bg-card">
            <div
                className="max-h-[420px] overflow-auto"
                role="table"
                aria-label={t('reports.baseline.title')}
            >
                <div role="rowgroup" className="sticky top-0 z-10">
                    <div
                        role="row"
                        className={cn(
                            ROW_CLASSES,
                            TABLE_HEAD_BAND_CLASSES,
                            'py-3 text-[11px]/4 font-bold tracking-[0.08em] text-white uppercase',
                        )}
                    >
                        <span role="columnheader">
                            {t('reports.columns.person')}
                        </span>
                        <span role="columnheader">
                            {t('reports.columns.activity')}
                        </span>
                        <span role="columnheader" className="text-right">
                            {t('reports.columns.normal')}
                        </span>
                        <span role="columnheader">
                            {t('reports.columns.vsUsual')}
                        </span>
                        <span role="columnheader" className="text-right">
                            {t('reports.columns.flags')}
                        </span>
                    </div>
                </div>
                <div role="rowgroup">
                    {rows.map((row) => {
                        const selected = row.userId === selectedId;

                        return (
                            <div
                                key={row.userId}
                                role="row"
                                className={cn(
                                    ROW_CLASSES,
                                    'relative border-b border-divider py-2.5 text-sm font-medium text-foreground last:border-b-0 hover:bg-accent/60',
                                    selected && 'bg-accent',
                                )}
                            >
                                <span
                                    role="cell"
                                    className="flex min-w-0 items-center gap-2"
                                >
                                    <UserAvatar
                                        user={{
                                            name: row.name,
                                            avatar: row.avatar,
                                        }}
                                        className="size-7"
                                        fallbackClassName={cn(
                                            AVATAR_INITIALS_CLASSES,
                                            'text-[11px]',
                                        )}
                                    />
                                    <span className="flex min-w-0 flex-col">
                                        <button
                                            type="button"
                                            aria-pressed={selected}
                                            onClick={() => onSelect(row.userId)}
                                            className="truncate text-left after:absolute after:inset-0 focus-visible:outline-none focus-visible:after:outline-2 focus-visible:after:-outline-offset-2 focus-visible:after:outline-ring"
                                        >
                                            {row.name}
                                        </button>
                                        <span className="truncate text-xs/4 text-muted-foreground">
                                            {roles[row.userId] ?? ''}
                                        </span>
                                    </span>
                                </span>
                                <span role="cell">
                                    <ActivityCell activity={row.activity} />
                                </span>
                                <span
                                    role="cell"
                                    className="text-right font-mono text-[13px] whitespace-nowrap"
                                >
                                    {row.low === null || row.high === null
                                        ? t('reports.baseline.noBaseline')
                                        : `${number(row.low)}–${formatPercentage(row.high, locale)}`}
                                </span>
                                <span role="cell">
                                    <VsUsualBadge vsUsual={row.vsUsual} />
                                </span>
                                <span
                                    role="cell"
                                    className="text-right font-mono text-[13px] font-bold"
                                >
                                    {row.usual === null
                                        ? '–'
                                        : row.flaggedPeriods.length}
                                </span>
                            </div>
                        );
                    })}
                </div>
            </div>
        </div>
    );
}
