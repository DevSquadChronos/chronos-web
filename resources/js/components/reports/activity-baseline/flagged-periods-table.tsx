import { Link } from '@inertiajs/react';
import { CircleCheck, Film, Keyboard } from 'lucide-react';
import type { ReactNode } from 'react';
import { useTranslation } from 'react-i18next';
import { formatDay } from '@/components/reports/activity-baseline/daily-activity-chart';
import ExportCsvLink from '@/components/reports/activity-baseline/export-csv-link';
import { Button } from '@/components/ui/button';
import { TABLE_HEAD_BAND_CLASSES } from '@/lib/dashboard';
import { useFormat } from '@/lib/format';
import { formatPercentage } from '@/lib/reports';
import { cn } from '@/lib/utils';
import { index as screencastsIndex } from '@/routes/screencasts';
import type { BaselineRow, FlaggedPeriod } from '@/types/reports';

const ROW_CLASSES =
    'grid min-w-min grid-cols-[minmax(120px,1fr)_minmax(120px,1fr)_minmax(72px,0.6fr)_minmax(88px,0.6fr)_minmax(248px,1.6fr)] items-center gap-x-4 px-4 tabular-nums';

type Props = {
    readonly row: BaselineRow;
    readonly periodLabel: string;
    readonly organization: string;
    readonly exportHref: string;
};

function evidenceUrl(
    organization: string,
    userId: number,
    period: FlaggedPeriod,
): string {
    return screencastsIndex.url(
        { organization },
        {
            query: {
                member: userId,
                view: 'day',
                date: period.date,
                from: period.start,
                to: period.end === '00:00' ? '23:59' : period.end,
                offset: period.offset,
            },
        },
    );
}

function Evidence({ href }: { readonly href: string }) {
    const { t } = useTranslation();

    return (
        <span className="flex gap-1">
            <Button asChild variant="ghost" size="xs">
                <Link href={href}>
                    <Film aria-hidden="true" />
                    {t('Screencasts', { context: 'short' })}
                </Link>
            </Button>
            <Button asChild variant="ghost" size="xs">
                <Link href={href}>
                    <Keyboard aria-hidden="true" />
                    {t('Input data')}
                </Link>
            </Button>
        </span>
    );
}

function EmptyState({
    title,
    body,
}: {
    readonly title: string;
    readonly body: string;
}) {
    return (
        <div className="flex flex-col items-center gap-1 rounded-2xl border border-dashed border-border px-6 py-10 text-center">
            <CircleCheck
                className="mb-1 size-5 text-muted-foreground"
                aria-hidden="true"
            />
            <p className="text-sm font-bold text-foreground">{title}</p>
            <p className="text-sm font-medium text-muted-foreground">{body}</p>
        </div>
    );
}

export default function FlaggedPeriodsTable({
    row,
    periodLabel,
    organization,
    exportHref,
}: Props) {
    const { t } = useTranslation();
    const { locale, number } = useFormat();
    const { low, high, flaggedPeriods } = row;
    const normal =
        low === null || high === null
            ? ''
            : `${number(low)}–${formatPercentage(high, locale)}`;
    const count = flaggedPeriods.length;
    const subtitle =
        low === null
            ? t('{{name}} · {{period}}', {
                  name: row.name,
                  period: periodLabel,
              })
            : t(
                  '{{name}} · {{count}} periods outside {{normal}} · {{period}}',
                  {
                      name: row.name,
                      count,
                      normal,
                      period: periodLabel,
                  },
              );

    let emptyState: ReactNode = null;

    if (low === null) {
        emptyState = (
            <EmptyState
                title={t('No baseline yet')}
                body={t(
                    '{{name}} needs 10 tracked days in the 8 weeks before this period before anything can be flagged.',
                    {
                        name: row.name,
                    },
                )}
            />
        );
    } else if (count === 0) {
        emptyState = (
            <EmptyState
                title={t('No periods outside the normal range')}
                body={t('{{name}} stayed within {{range}} for this period.', {
                    name: row.name,
                    range: normal,
                })}
            />
        );
    }

    return (
        <section className="flex flex-col gap-3">
            <div className="flex flex-wrap items-end justify-between gap-4">
                <div className="flex min-w-0 flex-col gap-0.5">
                    <h2 className="text-base/6 font-bold text-foreground">
                        {t('Flagged periods')}
                    </h2>
                    <p className="text-[13px]/[18px] font-medium text-muted-foreground">
                        {subtitle}
                    </p>
                </div>
                {count > 0 && <ExportCsvLink href={exportHref} />}
            </div>

            {emptyState ?? (
                <div className="min-w-0 overflow-hidden rounded-2xl border border-border bg-card">
                    <div
                        className="overflow-x-auto"
                        role="table"
                        aria-label={t('Flagged periods')}
                    >
                        <div
                            role="row"
                            className={cn(
                                ROW_CLASSES,
                                TABLE_HEAD_BAND_CLASSES,
                                'py-3 text-[11px]/4 font-bold tracking-[0.08em] text-white uppercase',
                            )}
                        >
                            <span role="columnheader">{t('Day')}</span>
                            <span role="columnheader">{t('Window')}</span>
                            <span role="columnheader" className="text-right">
                                {t('Activity')}
                            </span>
                            <span role="columnheader" className="text-right">
                                {t('Normal')}
                            </span>
                            <span role="columnheader">{t('Evidence')}</span>
                        </div>
                        {flaggedPeriods.map((period, index) => (
                            <div
                                key={`${period.date}-${period.start}-${index}`}
                                role="row"
                                className={cn(
                                    ROW_CLASSES,
                                    'border-b border-divider py-3 text-sm font-medium text-foreground last:border-b-0',
                                )}
                            >
                                <span role="cell" className="font-bold">
                                    {formatDay(period.date, locale)}
                                </span>
                                <span
                                    role="cell"
                                    className="font-mono text-[13px]"
                                >
                                    {period.start} – {period.end}
                                </span>
                                <span
                                    role="cell"
                                    className={cn(
                                        'text-right font-mono text-[13px] font-bold',
                                        period.direction === 'below'
                                            ? 'text-danger-600 dark:text-danger-300'
                                            : 'text-sky-700 dark:text-sky-300',
                                    )}
                                >
                                    {formatPercentage(period.activity, locale)}
                                </span>
                                <span
                                    role="cell"
                                    className="text-right font-mono text-[13px] text-muted-foreground"
                                >
                                    {normal}
                                </span>
                                <span role="cell">
                                    {row.canViewScreencasts ? (
                                        <Evidence
                                            href={evidenceUrl(
                                                organization,
                                                row.userId,
                                                period,
                                            )}
                                        />
                                    ) : (
                                        <span className="text-muted-foreground">
                                            –
                                        </span>
                                    )}
                                </span>
                            </div>
                        ))}
                    </div>
                </div>
            )}
        </section>
    );
}
