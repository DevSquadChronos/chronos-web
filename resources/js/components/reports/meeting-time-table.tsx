import { Download, Users } from 'lucide-react';
import { useTranslation } from 'react-i18next';
import { METRIC_FILL_COLORS } from '@/components/dashboard/metric-bar';
import SectionEmptyState from '@/components/dashboard/section-empty-state';
import InfoTip from '@/components/info-tip';
import { Button } from '@/components/ui/button';
import UserAvatar from '@/components/user-avatar';
import {
    AVATAR_INITIALS_CLASSES,
    TABLE_HEAD_BAND_CLASSES,
    formatHoursMinutes,
} from '@/lib/dashboard';
import { useFormat } from '@/lib/format';
import { METRIC_HINTS, formatPercentage } from '@/lib/reports';
import { cn } from '@/lib/utils';
import type { AppsMeetingsReport } from '@/types/reports';

type Props = {
    readonly meetings: Readonly<AppsMeetingsReport['meetings']>;
    readonly rangeLabel: string;
    readonly exportHref: string;
};

const ROW_CLASSES =
    'grid min-w-min grid-cols-[minmax(160px,1.4fr)_minmax(88px,1fr)_minmax(88px,1fr)_minmax(132px,1.2fr)] items-center gap-x-6 px-6 tabular-nums';

const COLUMNS = [
    { labelKey: 'Person', alignEnd: false },
    { labelKey: 'Meetings', alignEnd: true },
    { labelKey: 'Tracked', alignEnd: true },
    { labelKey: 'Share of tracked', alignEnd: false },
] as const;

function ShareCell({ percent }: { readonly percent: number | null }) {
    const { t } = useTranslation();
    const { locale } = useFormat();

    if (percent === null) {
        return (
            <div role="cell" className="text-muted-foreground">
                <span aria-hidden="true">—</span>
                <span className="sr-only">{t('No tracked time')}</span>
            </div>
        );
    }

    return (
        <div role="cell" className="flex items-center gap-3">
            <span
                className="h-1.5 min-w-10 flex-1 overflow-hidden rounded-[2px] bg-muted"
                aria-hidden="true"
            >
                <span
                    className={cn(
                        'block h-full min-w-[3px] rounded-[2px]',
                        METRIC_FILL_COLORS.series,
                    )}
                    style={{ width: `${Math.min(100, percent)}%` }}
                />
            </span>
            <span className="min-w-[4ch] text-right">
                {formatPercentage(percent, locale)}
            </span>
        </div>
    );
}

export default function MeetingTimeTable({
    meetings,
    rangeLabel,
    exportHref,
}: Props) {
    const { t } = useTranslation();
    const { locale } = useFormat();
    const { rows, total } = meetings;

    return (
        <section className="flex min-w-0 flex-col gap-3">
            <div className="flex flex-wrap items-end justify-between gap-4">
                <div className="flex flex-col gap-0.5">
                    <div className="-my-1 flex items-center gap-0.5">
                        <h2 className="text-base/6 font-bold text-foreground">
                            {t('Time in meetings')}
                        </h2>
                        <InfoTip label={t(METRIC_HINTS.meeting.label)}>
                            {t(METRIC_HINTS.meeting.text)}
                        </InfoTip>
                    </div>
                    <p className="text-[13px]/[18px] font-medium text-muted-foreground">
                        {t(
                            "Time in calls detected on each person's computer · {{range}}",
                            {
                                range: rangeLabel,
                            },
                        )}
                    </p>
                </div>

                <Button asChild variant="outline-neutral" size="sm">
                    <a href={exportHref} download>
                        <Download aria-hidden="true" />
                        {t('Export CSV')}
                    </a>
                </Button>
            </div>

            <div className="overflow-hidden rounded-2xl border border-border bg-card">
                {rows.length === 0 ? (
                    <SectionEmptyState
                        icon={Users}
                        tone="no-results"
                        framed={false}
                        title={t('No people to show')}
                        body={t('Try a wider date range or clear the filters.')}
                    />
                ) : null}

                {rows.length > 0 ? (
                    <div className="overflow-x-auto">
                        <div
                            role="table"
                            aria-label={t('Time in meetings')}
                            className="min-w-[560px]"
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
                                                column.alignEnd
                                                    ? 'text-right'
                                                    : undefined,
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
                                            <span className="truncate text-foreground">
                                                {row.name}
                                            </span>
                                        </div>
                                        <div
                                            role="cell"
                                            className="text-right font-semibold text-foreground"
                                        >
                                            {formatHoursMinutes(
                                                row.meetingSeconds,
                                                locale,
                                            )}
                                        </div>
                                        <div role="cell" className="text-right">
                                            {formatHoursMinutes(
                                                row.trackedSeconds,
                                                locale,
                                            )}
                                        </div>
                                        <ShareCell percent={row.sharePercent} />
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
                                    <div role="cell">{t('Total')}</div>
                                    <div role="cell" className="text-right">
                                        {formatHoursMinutes(
                                            total.meetingSeconds,
                                            locale,
                                        )}
                                    </div>
                                    <div role="cell" className="text-right">
                                        {formatHoursMinutes(
                                            total.trackedSeconds,
                                            locale,
                                        )}
                                    </div>
                                    <div role="cell">
                                        {total.sharePercent === null
                                            ? '—'
                                            : formatPercentage(
                                                  total.sharePercent,
                                                  locale,
                                              )}
                                    </div>
                                </div>
                            </div>
                        </div>
                    </div>
                ) : null}
            </div>
        </section>
    );
}
