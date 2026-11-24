import { Activity, Clock, PenLine, TriangleAlert, Video } from 'lucide-react';
import { useTranslation } from 'react-i18next';
import { MetricCard } from '@/components/dashboard/summary-metrics';
import DashboardWidget from '@/components/dashboard-widget';
import { formatHoursMinutes } from '@/lib/dashboard';
import { useFormat } from '@/lib/format';
import { formatPercentage } from '@/lib/reports';
import type { OverviewReport } from '@/types/reports';

type Props = {
    readonly overview?: Readonly<OverviewReport>;
    readonly caption: string;
};

function Cards({ overview, caption }: Props) {
    const { t } = useTranslation();
    const { locale, number } = useFormat();
    const totals = overview?.totals;
    const loading = t('common.loading');

    return (
        <div className="grid grid-cols-1 gap-4 @min-[640px]:grid-cols-2 @min-[1024px]:grid-cols-5">
            <MetricCard
                isFeatured
                label={t('reports.overview.cards.tracked')}
                icon={Clock}
                value={
                    totals
                        ? formatHoursMinutes(totals.trackedSeconds, locale)
                        : '—'
                }
                meta={totals ? caption : loading}
            />
            <MetricCard
                label={t('reports.overview.cards.activity')}
                icon={Activity}
                value={
                    totals?.activityPercent == null
                        ? '—'
                        : formatPercentage(totals.activityPercent, locale)
                }
                meta={
                    totals
                        ? t('reports.overview.cards.idleMeta', {
                              percent: formatPercentage(
                                  totals.idlePercent,
                                  locale,
                              ),
                          })
                        : loading
                }
            />
            <MetricCard
                label={t('reports.overview.cards.meetingTime')}
                icon={Video}
                value={
                    totals
                        ? formatHoursMinutes(totals.meetingSeconds, locale)
                        : '—'
                }
                meta={
                    totals
                        ? t('reports.overview.cards.meetingMeta', {
                              percent: formatPercentage(
                                  totals.meetingPercent,
                                  locale,
                              ),
                          })
                        : loading
                }
            />
            <MetricCard
                label={t('reports.overview.cards.manualTime')}
                icon={PenLine}
                value={
                    totals
                        ? formatPercentage(totals.manualPercent, locale)
                        : '—'
                }
                meta={
                    totals
                        ? t('reports.overview.cards.manualMeta', {
                              time: formatHoursMinutes(
                                  totals.manualSeconds,
                                  locale,
                              ),
                          })
                        : loading
                }
            />
            <MetricCard
                label={t('reports.overview.cards.offExpected')}
                icon={TriangleAlert}
                value={
                    totals ? number(totals.belowCount + totals.aboveCount) : '—'
                }
                meta={
                    totals
                        ? t('reports.overview.cards.offExpectedMeta', {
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
