import TimeByProjectAllDialog from '@/components/dashboard/time-by-project-all-dialog';
import TimeByProjectDonut from '@/components/dashboard/time-by-project-donut';
import DashboardWidget from '@/components/dashboard-widget';
import { Card, CardContent, CardHeader, CardTitle } from '@/components/ui/card';
import { Skeleton } from '@/components/ui/skeleton';

type TimeByProjectChartProps = {
    readonly title: string;
};

export default function TimeByProjectChart({ title }: TimeByProjectChartProps) {
    return (
        <Card className="flex-1">
            <CardHeader className="flex items-center justify-between gap-4">
                <CardTitle>{title}</CardTitle>
                <TimeByProjectAllDialog />
            </CardHeader>

            <CardContent className="flex flex-1 flex-col">
                <DashboardWidget
                    slot="timeByProject"
                    fallback={
                        <div className="flex flex-1 flex-col items-center gap-3 py-12">
                            <Skeleton className="size-40 rounded-full" />
                        </div>
                    }
                >
                    <TimeByProjectDonut />
                </DashboardWidget>
            </CardContent>
        </Card>
    );
}
