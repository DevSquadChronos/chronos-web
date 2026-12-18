import { Deferred, router } from '@inertiajs/react';
import type { ReactNode } from 'react';
import { useTranslation } from 'react-i18next';
import { Button } from '@/components/ui/button';

type DashboardWidgetProps = {
    readonly slot: string;
    readonly fallback: ReactNode;
    readonly children: ReactNode;
};

type DashboardWidgetRescueProps = {
    readonly slot: string;
    readonly reloading: boolean;
};

function DashboardWidgetRescue({
    slot,
    reloading,
}: DashboardWidgetRescueProps) {
    const { t } = useTranslation();

    return (
        <div className="flex flex-col items-start gap-2">
            <p className="text-sm font-medium text-muted-foreground">
                {t("This didn't load.")}
            </p>
            <Button
                variant="outline"
                size="sm"
                disabled={reloading}
                onClick={() => router.reload({ only: [slot] })}
            >
                {reloading ? t('Retrying…') : t('Retry')}
            </Button>
        </div>
    );
}

/**
 * Builds the `rescue` slot outside the widget's render so the deferred
 * failure state is not a component redefined on every render.
 */
function rescueFor(slot: string) {
    return function renderRescue({
        reloading,
    }: {
        readonly reloading: boolean;
    }) {
        return <DashboardWidgetRescue slot={slot} reloading={reloading} />;
    };
}

export default function DashboardWidget({
    slot,
    fallback,
    children,
}: DashboardWidgetProps) {
    return (
        <Deferred data={slot} fallback={fallback} rescue={rescueFor(slot)}>
            {children}
        </Deferred>
    );
}
