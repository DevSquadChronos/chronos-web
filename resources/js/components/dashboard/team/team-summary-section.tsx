import { usePage } from '@inertiajs/react';
import { useTranslation } from 'react-i18next';
import MetricBar from '@/components/dashboard/metric-bar';
import SummaryMetrics from '@/components/dashboard/summary-metrics';
import { useFormat } from '@/lib/format';
import type { TeamDashboardSummary } from '@/types/dashboard';

type PageProps = {
    summary: TeamDashboardSummary;
};

export default function TeamSummarySection() {
    const { t } = useTranslation();
    const { duration, number } = useFormat();
    const { summary } = usePage<PageProps>().props;

    const trackedCaption =
        summary.peopleCount === 0
            ? t('dashboard.team.noPeople')
            : t('dashboard.team.caption', {
                  count: summary.peopleCount,
                  duration: duration(
                      summary.trackedSeconds / summary.peopleCount,
                  ),
              });

    return (
        <SummaryMetrics
            trackedSeconds={summary.trackedSeconds}
            manualSeconds={summary.manualSeconds}
            idleSeconds={summary.idleSeconds}
            meetingSeconds={summary.meetingSeconds}
            trackedCaption={trackedCaption}
            productiveEmptyMeta={t('dashboard.summary.zeroTracked')}
        >
            <MetricBar
                label={t('dashboard.team.workingNow')}
                seconds={summary.workingNowCount}
                totalSeconds={summary.peopleCount}
                valueLabel={t('dashboard.team.workingOf', {
                    working: number(summary.workingNowCount),
                    total: number(summary.peopleCount),
                })}
                tone="success"
            />
        </SummaryMetrics>
    );
}
