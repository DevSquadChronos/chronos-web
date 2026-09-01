import { usePage } from '@inertiajs/react';
import DashboardWidget from '@/components/dashboard-widget';
import { Card, CardContent, CardHeader, CardTitle } from '@/components/ui/card';
import { Skeleton } from '@/components/ui/skeleton';
import type { TimeByRolePayload } from '@/types/dashboard';

type PageProps = {
    timeByRole: TimeByRolePayload;
};

type TimeByRoleListProps = {
    readonly title: string;
};

function TimeByRoleRows() {
    const { timeByRole } = usePage<PageProps>().props;
    const longest = Math.max(...timeByRole.map((row) => row.hours), 0);

    return (
        <div className="flex flex-col gap-5">
            {timeByRole.map((row) => (
                <div key={row.slug} className="flex flex-col gap-2">
                    <div className="flex items-baseline justify-between gap-4">
                        <span className="truncate text-sm font-medium">
                            {row.name}
                        </span>
                        <span className="shrink-0 text-sm text-muted-foreground tabular-nums">
                            {row.hours.toFixed(1)}h
                            <span className="ml-3 font-medium text-foreground">
                                {row.share}%
                            </span>
                        </span>
                    </div>

                    <div
                        className="h-2 w-full overflow-hidden rounded-full bg-muted"
                        aria-hidden="true"
                    >
                        <div
                            className="h-full rounded-full bg-primary"
                            style={{
                                width: `${longest > 0 ? (row.hours / longest) * 100 : 0}%`,
                            }}
                        />
                    </div>
                </div>
            ))}
        </div>
    );
}

export default function TimeByRoleList({ title }: TimeByRoleListProps) {
    return (
        <Card>
            <CardHeader>
                <CardTitle>{title}</CardTitle>
            </CardHeader>

            <CardContent>
                <DashboardWidget
                    slot="timeByRole"
                    fallback={
                        <div className="flex flex-col gap-5">
                            {['first', 'second', 'third', 'fourth'].map(
                                (row) => (
                                    <div
                                        key={`time-by-role-${row}`}
                                        className="flex flex-col gap-2"
                                    >
                                        <Skeleton className="h-4 w-40" />
                                        <Skeleton className="h-2 w-full" />
                                    </div>
                                ),
                            )}
                        </div>
                    }
                >
                    <TimeByRoleRows />
                </DashboardWidget>
            </CardContent>
        </Card>
    );
}
