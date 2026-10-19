import type { ReactNode } from 'react';
import DashboardWidget from '@/components/dashboard-widget';
import { Card, CardContent, CardHeader, CardTitle } from '@/components/ui/card';
import { Skeleton } from '@/components/ui/skeleton';
import { SECTION_CARD_CLASSES } from '@/lib/dashboard';

type Props = {
    readonly title?: string;
    readonly action?: ReactNode;
    readonly footer?: ReactNode;
    readonly slot: string;
    readonly children: ReactNode;
};

export default function SectionCard({
    title,
    action,
    footer,
    slot,
    children,
}: Props) {
    return (
        <Card className={SECTION_CARD_CLASSES}>
            {title === undefined ? null : (
                <CardHeader className="flex flex-wrap items-baseline justify-between gap-x-6 gap-y-2 px-0 pb-4">
                    <CardTitle className="text-base font-semibold">
                        {title}
                    </CardTitle>
                    {action}
                </CardHeader>
            )}

            <CardContent className="flex flex-1 flex-col px-0">
                <DashboardWidget
                    slot={slot}
                    fallback={
                        <div className="flex flex-col gap-3">
                            <Skeleton className="h-6 w-40" />
                            <Skeleton className="h-4 w-full" />
                            <Skeleton className="h-4 w-2/3" />
                        </div>
                    }
                >
                    {children}
                </DashboardWidget>
            </CardContent>

            {footer === undefined ? null : (
                <div className="flex justify-end pt-4">{footer}</div>
            )}
        </Card>
    );
}
