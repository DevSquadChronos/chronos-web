import type { LucideIcon } from 'lucide-react';
import { Card } from '@/components/ui/card';

type DashboardStatCardProps = {
    icon: LucideIcon;
    label: string;
    value: string;
};

export default function DashboardStatCard({
    icon: Icon,
    label,
    value,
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
                <p className="text-lg font-semibold">{value}</p>
            </div>
        </Card>
    );
}
