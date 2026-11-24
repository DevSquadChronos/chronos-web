import { Deferred, router } from '@inertiajs/react';
import type { ReactNode } from 'react';
import { useTranslation } from 'react-i18next';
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
    const { t } = useTranslation();

    return (
        <Deferred
            data={slot}
            fallback={fallback}
            rescue={({ reloading }) => (
                <div className="flex flex-col items-start gap-2">
                    <p className="text-sm font-medium text-muted-foreground">
                        {t('dashboard.widget.failed')}
                    </p>
                    <Button
                        variant="outline"
                        size="sm"
                        disabled={reloading}
                        onClick={() => router.reload({ only: [slot] })}
                    >
                        {reloading
                            ? t('dashboard.widget.retrying')
                            : t('dashboard.widget.retry')}
                    </Button>
                </div>
            )}
        >
            {children}
        </Deferred>
    );
}
