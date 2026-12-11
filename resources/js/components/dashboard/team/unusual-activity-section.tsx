import { usePage } from '@inertiajs/react';
import { CalendarX, Hourglass, Sparkles } from 'lucide-react';
import { useTranslation } from 'react-i18next';
import SectionEmptyState, {
    NothingToShowYet,
} from '@/components/dashboard/section-empty-state';
import { useFormat } from '@/lib/format';
import { cn } from '@/lib/utils';
import type {
    DashboardPeriod,
    TeamDashboardAlert,
    TeamDashboardSummary,
    TeamDashboardUnusualActivity,
} from '@/types/dashboard';

type PageProps = {
    unusualActivity: TeamDashboardUnusualActivity;
    summary: TeamDashboardSummary;
};

type Props = {
    readonly period: DashboardPeriod;
};

export default function UnusualActivitySection({ period }: Props) {
    const { t } = useTranslation();
    const { duration, number, locale } = useFormat();
    const { unusualActivity, summary } = usePage<PageProps>().props;

    const whenKeys = {
        today: 'today',
        yesterday: 'yesterday',
    } as const;
    const when = t(
        period === 'today' || period === 'yesterday'
            ? whenKeys[period]
            : 'in this period',
    );

    const describe = (alert: Readonly<TeamDashboardAlert>) => {
        if (alert.type === 'idle') {
            return {
                key: `idle-${alert.userId}`,
                icon: Hourglass,
                chip: 'bg-muted text-muted-foreground',
                title: t('{{name}}: {{percent}}% idle', {
                    name: alert.name,
                    percent: number(alert.idlePercent),
                }),
                body: t(
                    '{{duration}} with no keyboard or mouse activity, the highest of the people selected {{when}}.',
                    {
                        duration: duration(alert.idleSeconds),
                        when,
                    },
                ),
            };
        }

        return {
            key: 'absent',
            icon: CalendarX,
            chip: 'bg-danger-50 text-danger-700 dark:bg-danger-950 dark:text-danger-300',
            title: t('{{count}} days absent', { count: alert.days }),
            body: t(
                '{{names}} tracked no time on at least one workday {{when}}.',
                {
                    names: new Intl.ListFormat(locale, {
                        style: 'long',
                        type: 'conjunction',
                    }).format(alert.names),
                    count: alert.names.length,
                    when,
                },
            ),
        };
    };

    if (summary.trackedSeconds === 0) {
        return (
            <NothingToShowYet
                body={t(
                    'This fills in once the selected people track time in the period.',
                )}
            />
        );
    }

    if (unusualActivity.alerts.length === 0) {
        return (
            <SectionEmptyState
                icon={Sparkles}
                title={t('Nothing unusual')}
                body={t('No outliers among the people selected {{when}}', {
                    when,
                })}
            />
        );
    }

    return (
        <ul className="flex flex-col gap-4">
            {unusualActivity.alerts.map((alert) => {
                const { key, icon: Icon, chip, title, body } = describe(alert);

                return (
                    <li
                        key={key}
                        className="grid grid-cols-[auto_minmax(0,1fr)] items-start gap-3"
                    >
                        <span
                            aria-hidden="true"
                            className={cn(
                                'flex size-10 items-center justify-center rounded-full',
                                chip,
                            )}
                        >
                            <Icon className="size-5" />
                        </span>
                        <div className="flex min-w-0 flex-col gap-0.5">
                            <p className="text-sm/5 font-semibold text-foreground">
                                {title}
                            </p>
                            <p className="text-[13px]/[18px] font-medium text-pretty text-muted-foreground">
                                {body}
                            </p>
                        </div>
                    </li>
                );
            })}
        </ul>
    );
}
