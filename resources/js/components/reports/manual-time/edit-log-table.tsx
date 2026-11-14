import { History } from 'lucide-react';
import type { ReactNode } from 'react';
import SectionEmptyState from '@/components/dashboard/section-empty-state';
import PaginationFooter from '@/components/pagination-footer';
import ManualTimeHeading from '@/components/reports/manual-time/manual-time-heading';
import { TABLE_HEAD_BAND_CLASSES } from '@/lib/dashboard';
import {
    MANUAL_TIME_FRAME_CLASSES,
    formatSignedDuration,
} from '@/lib/manual-time';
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
    'Day',
    'Person',
    'Changed at',
    'Change',
    'Interval',
    'Difference',
    'Changed by',
    'Reason',
] as const;

const ROW_CLASSES =
    'grid min-w-min grid-cols-[minmax(104px,0.8fr)_minmax(140px,1fr)_minmax(140px,1fr)_minmax(88px,0.6fr)_minmax(232px,1.6fr)_minmax(96px,0.7fr)_minmax(140px,1fr)_minmax(200px,1.6fr)] items-center gap-x-6 px-6 tabular-nums';

const TYPE_LABELS: Record<ManualEditType, string> = {
    added: 'Added',
    edited: 'Edited',
    deleted: 'Deleted',
};

const TYPE_CLASSES: Record<ManualEditType, string> = {
    added: 'bg-success/10 text-success dark:bg-success/14',
    edited: 'bg-accent text-tekhelet dark:text-thistle',
    deleted:
        'bg-danger-50 text-danger-700 dark:bg-danger-950 dark:text-danger-300',
};

function formatChangedAt(instant: string, timezone: string): string {
    return new Intl.DateTimeFormat('en-US', {
        month: 'short',
        day: 'numeric',
        hour: '2-digit',
        minute: '2-digit',
        hour12: false,
        timeZone: timezone,
    }).format(new Date(instant));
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
                    <span className="sr-only">changed to</span>
                </>
            ) : null}
            {after === null ? null : (
                <span>{formatInterval(after, timezone)}</span>
            )}
        </div>
    );
}

export default function EditLogTable({ log, timezone, action }: Props) {
    return (
        <section className="flex flex-col gap-3">
            <ManualTimeHeading
                title="Edit log"
                description="Every time entry added, edited or deleted by hand, newest first."
                action={action}
            />

            <div className={cn(MANUAL_TIME_FRAME_CLASSES, '@container')}>
                {log.total === 0 ? (
                    <SectionEmptyState
                        icon={History}
                        framed={false}
                        title="No manual changes"
                        body="Nobody added, edited or deleted time by hand in this period."
                    />
                ) : (
                    <>
                        <div className="overflow-x-auto">
                            <div
                                role="table"
                                aria-label="Edit log"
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
                                                key={column}
                                                role="columnheader"
                                                className={cn(
                                                    'whitespace-nowrap',
                                                    column === 'Difference' &&
                                                        'text-right',
                                                )}
                                            >
                                                {column}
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
                                                    {TYPE_LABELS[entry.type]}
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
                                                {formatSignedDuration(
                                                    entry.differenceSeconds,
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
