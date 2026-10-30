import { Deferred, router } from '@inertiajs/react';
import type { ReactNode } from 'react';
import { Button } from '@/components/ui/button';

type DashboardWidgetProps = {
    readonly slot: string;
    readonly fallback: ReactNode;
    readonly children: ReactNode;
};

export default function DashboardWidget({
    slot,
    fallback,
    children,
}: DashboardWidgetProps) {
    return (
        <Deferred
            data={slot}
            fallback={fallback}
            rescue={({ reloading }) => (
                <div className="flex flex-col items-start gap-2">
                    <p className="text-sm font-medium text-muted-foreground">
                        This didn't load.
                    </p>
                    <Button
                        variant="outline"
                        size="sm"
                        disabled={reloading}
                        onClick={() => router.reload({ only: [slot] })}
                    >
                        {reloading ? 'Retrying…' : 'Retry'}
                    </Button>
                </div>
            )}
        >
            {children}
        </Deferred>
    );
}
