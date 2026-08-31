import type { LucideIcon } from 'lucide-react';
import DashboardWidget from '@/components/dashboard-widget';
import { Card } from '@/components/ui/card';
import { Skeleton } from '@/components/ui/skeleton';

type DashboardStatCardProps = {
    readonly icon: LucideIcon;
    readonly label: string;
    readonly value: string;
    readonly slot: string;
};

export default function DashboardStatCard({
    icon: Icon,
    label,
    value,
    slot,
}: DashboardStatCardProps) {
    return (
        <Card className="flex-row items-center gap-3 px-4 py-4">
            <div className="flex size-10 shrink-0 items-center justify-center rounded-full bg-primary/10 text-primary">
                <Icon className="size-5" />
            </div>
            <div>
                <p className="text-xs font-medium tracking-wide text-muted-foreground uppercase">
                    {label}
                </p>
                <DashboardWidget
                    slot={slot}
                    fallback={<Skeleton className="mt-1 h-6 w-16" />}
                >
                    <p className="text-lg font-semibold">{value}</p>
                </DashboardWidget>
            </div>
        </Card>
    );
}
