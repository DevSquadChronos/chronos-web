import { Users } from 'lucide-react';
import type { ReactNode } from 'react';
import { useTranslation } from 'react-i18next';
import SectionEmptyState from '@/components/dashboard/section-empty-state';
import ManualTimeHeading from '@/components/reports/manual-time/manual-time-heading';
import {
    TABLE_HEAD_BAND_CLASSES,
    formatDashboardDuration,
} from '@/lib/dashboard';
import { useFormat } from '@/lib/format';
import { MANUAL_TIME_FRAME_CLASSES } from '@/lib/manual-time';
import { cn } from '@/lib/utils';
import type { ManualTimeSummary } from '@/types/reports';

type Props = {
    readonly summary: ManualTimeSummary;
    readonly action?: ReactNode;
};

const COLUMNS = [
    { labelKey: 'reports.columns.person', alignEnd: false },
    { labelKey: 'reports.columns.manualTime', alignEnd: true },
    { labelKey: 'reports.columns.trackedTime', alignEnd: true },
    { labelKey: 'reports.columns.manualShare', alignEnd: true },
    { labelKey: 'reports.columns.edits', alignEnd: true },
] as const;

const ROW_CLASSES =
    'grid min-w-min grid-cols-[minmax(200px,1.6fr)_repeat(2,minmax(112px,1fr))_minmax(176px,1.2fr)_minmax(72px,0.6fr)] items-center gap-x-6 px-6 tabular-nums';

function ShareCell({
    share,
    isHighManual,
    isTotal = false,
}: {
    readonly share: number | null;
    readonly isHighManual: boolean;
    readonly isTotal?: boolean;
}) {
    const { t } = useTranslation();
    const { number } = useFormat();

    return (
        <div
            role="cell"
            className="flex items-center justify-end gap-2 whitespace-nowrap"
        >
            {isHighManual && !isTotal ? (
                <span className="inline-flex h-5 items-center rounded-full bg-danger-50 px-1.5 text-xs/4 font-bold tracking-[0.08em] text-danger-700 uppercase dark:bg-danger-950 dark:text-danger-300">
                    {t('reports.manualTime.highManual')}
                </span>
            ) : null}
            <span
                className={cn(
                    isHighManual &&
                        'font-bold text-danger-700 dark:text-danger-300',
                )}
            >
                {share === null
                    ? '—'
                    : number(share / 100, {
                          style: 'percent',
                          minimumFractionDigits: 1,
                          maximumFractionDigits: 1,
                      })}
            </span>
        </div>
    );
}

export default function ManualHoursTable({ summary, action }: Props) {
    const { t } = useTranslation();
    const { locale, number } = useFormat();
    const { rows, totals } = summary;

    return (
        <section className="flex flex-col gap-3">
            <ManualTimeHeading
                title={t('reports.manualTime.hoursByPerson.title')}
                description={t('reports.manualTime.hoursByPerson.description')}
                action={action}
            />

            <div className={MANUAL_TIME_FRAME_CLASSES}>
                {rows.length === 0 ? (
                    <SectionEmptyState
                        icon={Users}
                        framed={false}
                        title={t('reports.manualTime.empty.title')}
                        body={t('reports.manualTime.empty.body')}
                    />
                ) : (
                    <div className="overflow-x-auto">
                        <div
                            role="table"
                            aria-label={t(
                                'reports.manualTime.hoursByPerson.title',
                            )}
                            className="min-w-[760px]"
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
                                                column.alignEnd && 'text-right',
                                            )}
                                        >
                                            {t(column.labelKey)}
                                        </div>
                                    ))}
                                </div>
                            </div>

                            <div role="rowgroup">
                                {rows.map((row) => (
                                    <div
                                        key={row.userId}
                                        role="row"
                                        className={cn(
                                            ROW_CLASSES,
                                            'min-h-[52px] py-2 text-[13px]/[18px] font-medium text-body transition-colors not-last:border-b not-last:border-divider even:bg-muted/45 hover:bg-muted dark:even:bg-white/[0.025] dark:hover:bg-thistle/8',
                                        )}
                                    >
                                        <div
                                            role="cell"
                                            className="truncate text-foreground"
                                        >
                                            {row.name}
                                        </div>
                                        <div
                                            role="cell"
                                            className="text-right font-bold text-foreground"
                                        >
                                            {formatDashboardDuration(
                                                row.manualSeconds,
                                                locale,
                                            )}
                                        </div>
                                        <div role="cell" className="text-right">
                                            {formatDashboardDuration(
                                                row.trackedSeconds,
                                                locale,
                                            )}
                                        </div>
                                        <ShareCell
                                            share={row.share}
                                            isHighManual={row.isHighManual}
                                        />
                                        <div role="cell" className="text-right">
                                            {number(row.edits)}
                                        </div>
                                    </div>
                                ))}
                            </div>

                            <div role="rowgroup">
                                <div
                                    role="row"
                                    className={cn(
                                        ROW_CLASSES,
                                        'min-h-11 border-t border-input bg-accent py-2 text-sm/5 font-extrabold text-foreground dark:bg-white/[0.06]',
                                    )}
                                >
                                    <div role="cell" className="truncate">
                                        {t('reports.manualTime.totalPeople', {
                                            count: rows.length,
                                        })}
                                    </div>
                                    <div role="cell" className="text-right">
                                        {formatDashboardDuration(
                                            totals.manualSeconds,
                                            locale,
                                        )}
                                    </div>
                                    <div role="cell" className="text-right">
                                        {formatDashboardDuration(
                                            totals.trackedSeconds,
                                            locale,
                                        )}
                                    </div>
                                    <ShareCell
                                        share={totals.share}
                                        isHighManual={totals.isHighManual}
                                        isTotal
                                    />
                                    <div role="cell" className="text-right">
                                        {number(totals.edits)}
                                    </div>
                                </div>
                            </div>
                        </div>
                    </div>
                )}
            </div>
        </section>
    );
}
