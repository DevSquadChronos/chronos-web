import { History } from 'lucide-react';
import type { ReactNode } from 'react';
import { useTranslation } from 'react-i18next';
import SectionEmptyState from '@/components/dashboard/section-empty-state';
import PaginationFooter from '@/components/pagination-footer';
import ManualTimeHeading from '@/components/reports/manual-time/manual-time-heading';
import { TABLE_HEAD_BAND_CLASSES } from '@/lib/dashboard';
import { formatDate, useFormat } from '@/lib/format';
import { MANUAL_TIME_FRAME_CLASSES } from '@/lib/manual-time';
import { formatClock, formatDayLabel } from '@/lib/time-entries';
import { cn } from '@/lib/utils';
import type {
    ManualEditInterval,
    ManualEditLog,
    ManualEditType,
} from '@/types/reports';

type Props = {
    readonly log: ManualEditLog;
    readonly timezone: string;
    readonly action?: ReactNode;
};

const RELOAD_ONLY = ['manualEditLog'];

const COLUMNS = [
    { labelKey: 'reports.columns.day', alignEnd: false },
    { labelKey: 'reports.columns.person', alignEnd: false },
    {
        labelKey: 'reports.manualTime.editLog.columns.changedAt',
        alignEnd: false,
    },
    { labelKey: 'reports.manualTime.editLog.columns.change', alignEnd: false },
    {
        labelKey: 'reports.manualTime.editLog.columns.interval',
        alignEnd: false,
    },
    { labelKey: 'reports.columns.difference', alignEnd: true },
    {
        labelKey: 'reports.manualTime.editLog.columns.changedBy',
        alignEnd: false,
    },
    { labelKey: 'reports.manualTime.editLog.columns.reason', alignEnd: false },
] as const;

const ROW_CLASSES =
    'grid min-w-min grid-cols-[minmax(104px,0.8fr)_minmax(140px,1fr)_minmax(140px,1fr)_minmax(88px,0.6fr)_minmax(232px,1.6fr)_minmax(96px,0.7fr)_minmax(140px,1fr)_minmax(200px,1.6fr)] items-center gap-x-6 px-6 tabular-nums';

const TYPE_LABEL_KEYS: Record<ManualEditType, string> = {
    added: 'reports.manualTime.editLog.types.added',
    edited: 'reports.manualTime.editLog.types.edited',
    deleted: 'reports.manualTime.editLog.types.deleted',
};

const TYPE_CLASSES: Record<ManualEditType, string> = {
    added: 'bg-success/10 text-success dark:bg-success/14',
    edited: 'bg-accent text-tekhelet dark:text-thistle',
    deleted:
        'bg-danger-50 text-danger-700 dark:bg-danger-950 dark:text-danger-300',
};

function formatChangedAt(
    instant: string,
    timezone: string,
    locale: string,
): string {
    return formatDate(
        instant,
        {
            month: 'short',
            day: 'numeric',
            hour: '2-digit',
            minute: '2-digit',
            hourCycle: 'h23',
            timeZone: timezone,
        },
        locale,
    );
}

function formatSignedDifference(
    seconds: number,
    duration: (seconds: number, style: 'full') => string,
): string {
    const sign = seconds < 0 ? '-' : '+';

    return `${sign}${duration(Math.abs(Math.round(seconds)), 'full')}`;
}

function formatInterval(
    interval: Readonly<ManualEditInterval>,
    timezone: string,
): string {
    return `${formatClock(interval.startedAt, timezone)} – ${formatClock(interval.endedAt, timezone)}`;
}

function IntervalCell({
    before,
    after,
    timezone,
}: {
    readonly before: ManualEditInterval | null;
    readonly after: ManualEditInterval | null;
    readonly timezone: string;
}) {
    const { t } = useTranslation();

    return (
        <div role="cell" className="whitespace-nowrap">
            {before === null ? null : (
                <span
                    className={cn(
                        after !== null && 'text-muted-foreground line-through',
                    )}
                >
                    {formatInterval(before, timezone)}
                </span>
            )}
            {before !== null && after !== null ? (
                <>
                    <span aria-hidden="true" className="px-1.5">
                        →
                    </span>
                    <span className="sr-only">
                        {t('reports.manualTime.editLog.changedTo')}
                    </span>
                </>
            ) : null}
            {after === null ? null : (
                <span>{formatInterval(after, timezone)}</span>
            )}
        </div>
    );
}

export default function EditLogTable({ log, timezone, action }: Props) {
    const { t } = useTranslation();
    const { locale, duration } = useFormat();

    return (
        <section className="flex flex-col gap-3">
            <ManualTimeHeading
                title={t('reports.manualTime.editLog.title')}
                description={t('reports.manualTime.editLog.description')}
                action={action}
            />

            <div className={cn(MANUAL_TIME_FRAME_CLASSES, '@container')}>
                {log.total === 0 ? (
                    <SectionEmptyState
                        icon={History}
                        framed={false}
                        title={t('reports.manualTime.editLog.empty.title')}
                        body={t('reports.manualTime.editLog.empty.body')}
                    />
                ) : (
                    <>
                        <div className="overflow-x-auto">
                            <div
                                role="table"
                                aria-label={t(
                                    'reports.manualTime.editLog.title',
                                )}
                                className="min-w-[1240px]"
                            >
                                <div role="rowgroup">
                                    <div
                                        role="row"
                                        className={cn(
                                            ROW_CLASSES,
                                            TABLE_HEAD_BAND_CLASSES,
                                            'h-11 text-xs/4 font-bold tracking-[0.04em] text-[#e7e3f0] uppercase dark:text-[#f2f0f7]',
                                        )}
                                    >
                                        {COLUMNS.map((column) => (
                                            <div
                                                key={column.labelKey}
                                                role="columnheader"
                                                className={cn(
                                                    'whitespace-nowrap',
                                                    column.alignEnd &&
                                                        'text-right',
                                                )}
                                            >
                                                {t(column.labelKey)}
                                            </div>
                                        ))}
                                    </div>
                                </div>

                                <div role="rowgroup">
                                    {log.data.map((entry) => (
                                        <div
                                            key={entry.id}
                                            role="row"
                                            className={cn(
                                                ROW_CLASSES,
                                                'min-h-[52px] py-2 text-[13px]/[18px] font-medium text-body transition-colors not-last:border-b not-last:border-divider even:bg-muted/45 hover:bg-muted dark:even:bg-white/[0.025] dark:hover:bg-thistle/8',
                                            )}
                                        >
                                            <div
                                                role="cell"
                                                className="whitespace-nowrap"
                                            >
                                                {formatDayLabel(
                                                    entry.day,
                                                    timezone,
                                                    locale,
                                                )}
                                            </div>
                                            <div
                                                role="cell"
                                                className="truncate text-foreground"
                                            >
                                                {entry.person}
                                            </div>
                                            <div
                                                role="cell"
                                                className="whitespace-nowrap"
                                            >
                                                <time
                                                    dateTime={entry.changedAt}
                                                >
                                                    {formatChangedAt(
                                                        entry.changedAt,
                                                        timezone,
                                                        locale,
                                                    )}
                                                </time>
                                            </div>
                                            <div role="cell">
                                                <span
                                                    className={cn(
                                                        'inline-flex h-5 items-center rounded-full px-1.5 text-xs/4 font-bold tracking-[0.08em] uppercase',
                                                        TYPE_CLASSES[
                                                            entry.type
                                                        ],
                                                    )}
                                                >
                                                    {t(
                                                        TYPE_LABEL_KEYS[
                                                            entry.type
                                                        ],
                                                    )}
                                                </span>
                                            </div>
                                            <IntervalCell
                                                before={entry.before}
                                                after={entry.after}
                                                timezone={timezone}
                                            />
                                            <div
                                                role="cell"
                                                className={cn(
                                                    'text-right font-bold whitespace-nowrap',
                                                    entry.differenceSeconds < 0
                                                        ? 'text-danger-700 dark:text-danger-300'
                                                        : 'text-foreground',
                                                )}
                                            >
                                                {formatSignedDifference(
                                                    entry.differenceSeconds,
                                                    duration,
                                                )}
                                            </div>
                                            <div
                                                role="cell"
                                                className="truncate"
                                            >
                                                {entry.changedBy}
                                            </div>
                                            <div
                                                role="cell"
                                                className="break-words text-muted-foreground"
                                            >
                                                {entry.reason}
                                            </div>
                                        </div>
                                    ))}
                                </div>
                            </div>
                        </div>
                        <PaginationFooter paginator={log} only={RELOAD_ONLY} />
                    </>
                )}
            </div>
        </section>
    );
}
