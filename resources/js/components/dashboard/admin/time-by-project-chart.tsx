import { usePage } from '@inertiajs/react';
import TimeByProjectAllDialog from '@/components/dashboard/admin/time-by-project-all-dialog';
import TimeByProjectBars from '@/components/dashboard/admin/time-by-project-bars';
import DashboardWidget from '@/components/dashboard-widget';
import { Card, CardContent, CardHeader, CardTitle } from '@/components/ui/card';
import { Skeleton } from '@/components/ui/skeleton';
import { formatDateSpan } from '@/lib/dashboard';
import { useFormat } from '@/lib/format';
import { resolveDateRange } from '@/lib/resolve-date-range';
import type { DashboardRange } from '@/types/admin-dashboard';

type PageProps = {
    range: DashboardRange;
};

type TimeByProjectChartProps = {
    readonly title: string;
};

export default function TimeByProjectChart({ title }: TimeByProjectChartProps) {
    const { locale } = useFormat();
    const { range } = usePage<PageProps>().props;
    const { startDate, endDate } = resolveDateRange(range);

    return (
        <Card className="flex-1 gap-0 p-5">
            <CardHeader className="flex items-center justify-between px-0">
                <CardTitle>{title}</CardTitle>
                <p className="text-sm text-slate-400">
                    {formatDateSpan(startDate, endDate, locale)}
                </p>
            </CardHeader>

            <CardContent className="flex flex-1 flex-col px-0 pt-5">
                <DashboardWidget
                    slot="timeByProject"
                    fallback={
                        <div className="flex flex-1 flex-col gap-3">
                            {['first', 'second', 'third'].map((row) => (
                                <div
                                    key={`time-by-project-${row}`}
                                    className="flex flex-col gap-2"
                                >
                                    <Skeleton className="h-4 w-32" />
                                    <Skeleton className="h-2 w-full" />
                                </div>
                            ))}
                        </div>
                    }
                >
                    <TimeByProjectBars />
                </DashboardWidget>

                <div className="mt-3 flex justify-end">
                    <TimeByProjectAllDialog />
                </div>
            </CardContent>
        </Card>
    );
}
