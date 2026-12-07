import { Activity, Clock, PenLine, TriangleAlert, Video } from 'lucide-react';
import { useTranslation } from 'react-i18next';
import { MetricCard } from '@/components/dashboard/summary-metrics';
import DashboardWidget from '@/components/dashboard-widget';
import { formatHoursMinutes } from '@/lib/dashboard';
import { useFormat } from '@/lib/format';
import { METRIC_HINTS, formatPercentage } from '@/lib/reports';
import type { OverviewReport } from '@/types/reports';

type Props = {
    readonly overview?: Readonly<OverviewReport>;
    readonly caption: string;
};

function Cards({ overview, caption }: Props) {
    const { t } = useTranslation();
    const { locale, number } = useFormat();
    const totals = overview?.totals;
    const loading = t('Loading…');

    return (
        <div className="grid grid-cols-1 gap-4 @min-[640px]:grid-cols-2 @min-[1024px]:grid-cols-5">
            <MetricCard
                isFeatured
                label={t('Tracked')}
                icon={Clock}
                value={
                    totals
                        ? formatHoursMinutes(totals.trackedSeconds, locale)
                        : '—'
                }
                meta={totals ? caption : loading}
            />
            <MetricCard
                label={t('Activity')}
                hint={{
                    label: t(METRIC_HINTS.activity.label),
                    text: t(METRIC_HINTS.activity.text),
                }}
                icon={Activity}
                value={
                    totals?.activityPercent == null
                        ? '—'
                        : formatPercentage(totals.activityPercent, locale)
                }
                meta={
                    totals
                        ? t('Idle {{percent}} of tracked time', {
                              percent: formatPercentage(
                                  totals.idlePercent,
                                  locale,
                              ),
                          })
                        : loading
                }
            />
            <MetricCard
                label={t('Meeting time')}
                hint={{
                    label: t(METRIC_HINTS.meeting.label),
                    text: t(METRIC_HINTS.meeting.text),
                }}
                icon={Video}
                value={
                    totals
                        ? formatHoursMinutes(totals.meetingSeconds, locale)
                        : '—'
                }
                meta={
                    totals
                        ? t('{{percent}} of tracked time', {
                              percent: formatPercentage(
                                  totals.meetingPercent,
                                  locale,
                              ),
                          })
                        : loading
                }
            />
            <MetricCard
                label={t('Manual time')}
                hint={{
                    label: t(METRIC_HINTS.manual.label),
                    text: t(METRIC_HINTS.manual.text),
                }}
                icon={PenLine}
                value={
                    totals
                        ? formatPercentage(totals.manualPercent, locale)
                        : '—'
                }
                meta={
                    totals
                        ? t('{{time}} added by hand', {
                              time: formatHoursMinutes(
                                  totals.manualSeconds,
                                  locale,
                              ),
                          })
                        : loading
                }
            />
            <MetricCard
                label={t('Off expected hours')}
                hint={{
                    label: t(METRIC_HINTS.offExpected.label),
                    text: t(METRIC_HINTS.offExpected.text),
                }}
                icon={TriangleAlert}
                value={
                    totals ? number(totals.belowCount + totals.aboveCount) : '—'
                }
                meta={
                    totals
                        ? t('{{below}} below · {{above}} above expected', {
                              below: number(totals.belowCount),
                              above: number(totals.aboveCount),
                          })
                        : loading
                }
            />
        </div>
    );
}

export default function OverviewSummaryCards({ overview, caption }: Props) {
    return (
        <DashboardWidget slot="overview" fallback={<Cards caption={caption} />}>
            <Cards overview={overview} caption={caption} />
        </DashboardWidget>
    );
}
