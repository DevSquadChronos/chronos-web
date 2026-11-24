import { router, usePage } from '@inertiajs/react';
import { ArrowRight } from 'lucide-react';
import { useState } from 'react';
import { useTranslation } from 'react-i18next';
import {
    SectionCardHeader,
    TableSkeleton,
} from '@/components/dashboard/section-card';
import DashboardWidget from '@/components/dashboard-widget';
import {
    Dialog,
    DialogContent,
    DialogDescription,
    DialogHeader,
    DialogTitle,
    DialogTrigger,
} from '@/components/ui/dialog';
import { useFormat } from '@/lib/format';
import type {
    CompanyDashboardPageProps,
    CompanyTimeByProject,
} from '@/types/company-dashboard';
import ChangeBadge from './change-badge';
import { formatHours, formatPercentValue } from './format';

const TOP = 6;

const HEAD_CLASSES =
    'px-3 text-left text-xs font-bold tracking-[0.08em] whitespace-nowrap text-white uppercase first:pl-6 last:pr-6';

const CELL_CLASSES = 'px-3 py-3.5 first:pl-6 last:pr-6';

function ProjectRows() {
    const { timeByProject } = usePage<CompanyDashboardPageProps>().props;

    return timeByProject === undefined ? null : (
        <ProjectsTable rows={timeByProject.rows} />
    );
}

function ProjectsTable({
    rows,
}: {
    readonly rows: CompanyTimeByProject['rows'];
}) {
    const { t } = useTranslation();
    const { locale, number } = useFormat();

    if (rows.length === 0) {
        return (
            <p className="rounded-2xl border border-border bg-card py-8 text-center text-sm font-medium text-muted-foreground">
                {t('dashboard.company.noTimeInPeriod')}
            </p>
        );
    }

    return (
        <div className="overflow-hidden rounded-2xl border border-border bg-card">
            <div className="overflow-x-auto">
                <table className="w-full text-sm">
                    <caption className="sr-only">
                        {t('dashboard.timeByProject.title')}
                    </caption>
                    <thead className="[--band-end:var(--color-oxford)] [background:radial-gradient(60%_260%_at_0_0,rgb(122_52_173/0.55),transparent_60%),linear-gradient(180deg,#140b2e,var(--band-end))] dark:[--band-end:#0b1122]">
                        <tr className="h-11">
                            <th scope="col" className={HEAD_CLASSES}>
                                {t('dashboard.table.project')}
                            </th>
                            <th
                                scope="col"
                                className={`${HEAD_CLASSES} text-right`}
                            >
                                {t('dashboard.table.hours')}
                            </th>
                            <th scope="col" className={HEAD_CLASSES}>
                                {t('dashboard.table.share')}
                            </th>
                            <th scope="col" className={HEAD_CLASSES}>
                                {t('dashboard.table.change')}
                            </th>
                            <th
                                scope="col"
                                className={`${HEAD_CLASSES} text-right`}
                            >
                                {t('dashboard.table.people')}
                            </th>
                        </tr>
                    </thead>
                    <tbody className="[&>tr:nth-child(even)]:bg-muted/45 dark:[&>tr:nth-child(even)]:bg-white/[0.025]">
                        {rows.map((row) => (
                            <tr
                                key={row.projectId}
                                className="border-b border-divider last:border-0"
                            >
                                <td className={CELL_CLASSES}>
                                    <p className="font-semibold text-foreground">
                                        {row.name}
                                    </p>
                                    {row.team === null ? null : (
                                        <p className="text-[13px]/[18px] font-medium text-muted-foreground">
                                            {row.team}
                                        </p>
                                    )}
                                </td>
                                <td
                                    className={`${CELL_CLASSES} text-right font-semibold whitespace-nowrap tabular-nums`}
                                >
                                    {formatHours(row.trackedSeconds, locale)}
                                </td>
                                <td className={CELL_CLASSES}>
                                    <div className="flex items-center gap-3">
                                        <div
                                            className="h-1.5 w-12 shrink-0 overflow-hidden rounded-full bg-muted"
                                            aria-hidden="true"
                                        >
                                            <div
                                                className="h-full rounded-full bg-series-1"
                                                style={{
                                                    width: `${Math.min(100, row.sharePercent)}%`,
                                                }}
                                            />
                                        </div>
                                        <span className="text-muted-foreground tabular-nums">
                                            {formatPercentValue(
                                                row.sharePercent,
                                            )}
                                        </span>
                                    </div>
                                </td>
                                <td className={CELL_CLASSES}>
                                    <ChangeBadge change={row.change} unit="%" />
                                </td>
                                <td
                                    className={`${CELL_CLASSES} text-right tabular-nums`}
                                >
                                    {number(row.people)}
                                </td>
                            </tr>
                        ))}
                    </tbody>
                </table>
            </div>
        </div>
    );
}

function ViewAllDialog() {
    const { t } = useTranslation();
    const [loading, setLoading] = useState(false);
    const { timeByProject, timeByProjectAll } =
        usePage<CompanyDashboardPageProps>().props;

    if (timeByProject === undefined || timeByProject.totalProjects <= TOP) {
        return undefined;
    }

    const handleOpenChange = (open: boolean) => {
        if (open) {
            setLoading(true);
            router.reload({
                only: ['timeByProjectAll'],
                onFinish: () => setLoading(false),
            });
        }
    };

    return (
        <Dialog onOpenChange={handleOpenChange}>
            <DialogTrigger className="inline-flex shrink-0 items-center gap-1.5 rounded-full px-1.5 text-[13px]/[18px] font-semibold text-brand transition-colors hover:bg-accent focus-visible:ring-2 focus-visible:ring-ring focus-visible:outline-none">
                {t('dashboard.company.viewAllProjects', {
                    count: timeByProject.totalProjects,
                })}
                <ArrowRight className="size-4" aria-hidden="true" />
            </DialogTrigger>

            <DialogContent className="sm:max-w-4xl">
                <DialogHeader>
                    <DialogTitle>
                        {t('dashboard.timeByProject.allProjects')}
                    </DialogTitle>
                    <DialogDescription>
                        {t('dashboard.company.allProjectsDescription')}
                    </DialogDescription>
                </DialogHeader>

                {loading || timeByProjectAll === undefined ? (
                    <TableSkeleton />
                ) : (
                    <div className="max-h-[60vh] overflow-y-auto">
                        <ProjectsTable rows={timeByProjectAll.rows} />
                    </div>
                )}
            </DialogContent>
        </Dialog>
    );
}

export default function TimeByProjectTable() {
    const { t } = useTranslation();
    const { number } = useFormat();
    const { timeByProject } = usePage<CompanyDashboardPageProps>().props;
    const subtitle =
        timeByProject === undefined
            ? t('dashboard.timeByProject.topSorted')
            : t('dashboard.timeByProject.topOf', {
                  shown: number(Math.min(TOP, timeByProject.totalProjects)),
                  total: number(timeByProject.totalProjects),
                  count: timeByProject.totalProjects,
              });

    return (
        <div className="flex min-w-0 flex-col">
            <SectionCardHeader
                title={t('dashboard.timeByProject.title')}
                subtitle={subtitle}
                action={<ViewAllDialog />}
            />
            <DashboardWidget slot="timeByProject" fallback={<TableSkeleton />}>
                <ProjectRows />
            </DashboardWidget>
        </div>
    );
}
