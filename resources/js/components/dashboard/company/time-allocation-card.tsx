import { usePage } from '@inertiajs/react';
import { Lightbulb } from 'lucide-react';
import { useTranslation } from 'react-i18next';
import SectionCard, {
    ChartSkeleton,
} from '@/components/dashboard/section-card';
import { useFormat } from '@/lib/format';
import { cn } from '@/lib/utils';
import type { CompanyDashboardPageProps } from '@/types/company-dashboard';
import { formatHours, formatPercentValue } from './format';
import NotAvailableYet from './not-available-yet';

const CATEGORY = {
    project: {
        labelKey: 'Project work',
        color: 'bg-series-1',
    },
    idle: {
        labelKey: 'Idle',
        color: 'bg-slate-400 dark:bg-slate-500',
    },
} as const;

function Allocation() {
    const { t } = useTranslation();
    const { locale } = useFormat();
    const { timeAllocation } = usePage<CompanyDashboardPageProps>().props;

    if (timeAllocation === undefined) {
        return null;
    }

    return (
        <div className="flex flex-col gap-5">
            <div
                className="flex h-3 w-full overflow-hidden rounded-full bg-muted"
                aria-hidden="true"
            >
                {timeAllocation.categories.map((category) => (
                    <div
                        key={category.key}
                        className={cn('h-full', CATEGORY[category.key].color)}
                        style={{ width: `${category.sharePercent}%` }}
                    />
                ))}
            </div>

            <ul className="flex flex-col gap-3">
                {timeAllocation.categories.map((category) => (
                    <li
                        key={category.key}
                        className="flex items-center gap-3 text-sm"
                    >
                        <span
                            className={cn(
                                'size-2.5 shrink-0 rounded-full',
                                CATEGORY[category.key].color,
                            )}
                            aria-hidden="true"
                        />
                        <span className="flex-1 font-medium text-foreground">
                            {t(CATEGORY[category.key].labelKey)}
                        </span>
                        <span className="text-muted-foreground tabular-nums">
                            {formatHours(category.seconds, locale)}
                        </span>
                        <span className="w-10 text-right font-semibold tabular-nums">
                            {formatPercentValue(category.sharePercent)}
                        </span>
                    </li>
                ))}
                <li className="flex items-center gap-3 text-sm">
                    <span
                        className="size-2.5 shrink-0 rounded-full border border-dashed border-muted-foreground"
                        aria-hidden="true"
                    />
                    <span className="flex-1 font-medium text-foreground">
                        {t('Meetings')}
                    </span>
                    <NotAvailableYet compact />
                </li>
            </ul>

            {timeAllocation.insight === null ? null : (
                <p className="flex items-start gap-2 rounded-xl bg-accent px-4 py-3 text-[13px]/[18px] font-medium text-accent-foreground">
                    <Lightbulb
                        className="mt-0.5 size-4 shrink-0"
                        aria-hidden="true"
                    />
                    {t(
                        '{{percent}} of tracked time is idle, most of it in {{team}}.',
                        {
                            percent: formatPercentValue(
                                timeAllocation.insight.sharePercent,
                            ),
                            team: timeAllocation.insight.team,
                        },
                    )}
                </p>
            )}
        </div>
    );
}

export default function TimeAllocationCard() {
    const { t } = useTranslation();
    const { locale } = useFormat();
    const { timeAllocation } = usePage<CompanyDashboardPageProps>().props;

    return (
        <SectionCard
            title={t('Time allocation')}
            subtitle={
                timeAllocation === undefined
                    ? t('Share of tracked time')
                    : t('Share of {{hours}} tracked', {
                          hours: formatHours(
                              timeAllocation.trackedSeconds,
                              locale,
                          ),
                      })
            }
            slot="timeAllocation"
            fallback={<ChartSkeleton />}
        >
            <Allocation />
        </SectionCard>
    );
}
