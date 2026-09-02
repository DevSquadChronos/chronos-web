import { Clock } from 'lucide-react';
import DashboardWidget from '@/components/dashboard-widget';
import { Button } from '@/components/ui/button';
import { Card, CardContent, CardHeader, CardTitle } from '@/components/ui/card';
import { Skeleton } from '@/components/ui/skeleton';
import { cn } from '@/lib/utils';

type DashboardTrackerPanelProps = {
    readonly title: string;
    readonly slot: string;
    readonly className?: string;
    readonly dayCount?: number;
};

export default function DashboardTrackerPanel({
    title,
    slot,
    className,
    dayCount,
}: DashboardTrackerPanelProps) {
    return (
        <Card className={cn('flex-1', className)}>
            <CardHeader>
                <CardTitle>{title}</CardTitle>
            </CardHeader>

            <CardContent className="flex flex-1 flex-col items-center justify-center gap-3 py-12 text-center">
                <DashboardWidget
                    slot={slot}
                    fallback={
                        <div className="flex w-full flex-col items-center gap-3">
                            <Skeleton className="h-8 w-full" />
                            <Skeleton className="h-4 w-40" />
                            <Skeleton className="h-4 w-56" />
                        </div>
                    }
                >
                    <div className="flex flex-col items-center gap-3">
                        {dayCount ? (
                            <div
                                className="flex w-full items-end gap-1"
                                aria-hidden="true"
                            >
                                {Array.from({ length: dayCount }, (_, day) => (
                                    <div
                                        key={`empty-day-${day}`}
                                        className="h-8 flex-1 rounded-sm bg-muted"
                                    />
                                ))}
                            </div>
                        ) : (
                            <div className="flex size-12 items-center justify-center rounded-full bg-muted text-muted-foreground">
                                <Clock className="size-6" />
                            </div>
                        )}

                        <div>
                            <p className="font-semibold">
                                No hours tracked yet
                            </p>
                            <p className="text-sm text-muted-foreground">
                                Time shows up here as soon as someone runs the
                                tracker.
                            </p>
                        </div>

                        <Button variant="outline" size="sm">
                            Open tracker
                        </Button>
                    </div>
                </DashboardWidget>
            </CardContent>
        </Card>
    );
}
