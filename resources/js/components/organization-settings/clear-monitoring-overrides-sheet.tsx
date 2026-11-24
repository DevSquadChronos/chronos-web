import { router } from '@inertiajs/react';
import { useState } from 'react';
import { useTranslation } from 'react-i18next';
import { Button } from '@/components/ui/button';
import {
    Sheet,
    SheetBody,
    SheetContent,
    SheetDescription,
    SheetFooter,
    SheetHeader,
    SheetTitle,
} from '@/components/ui/sheet';
import type {
    EffectiveMonitoring,
    MonitoringOption,
    MonitoringOverrides,
} from '@/types/monitoring';

type Props = {
    readonly title: string;
    readonly destroyUrl: string;
    readonly effective: EffectiveMonitoring;
    readonly inherited: EffectiveMonitoring;
    readonly overrides: MonitoringOverrides;
    readonly screenshotIntervalOptions: readonly MonitoringOption[];
    readonly idleReminderOptions: readonly MonitoringOption[];
};

type FieldKey = keyof MonitoringOverrides;

export default function ClearMonitoringOverridesSheet({
    title,
    destroyUrl,
    effective,
    inherited,
    overrides,
    screenshotIntervalOptions,
    idleReminderOptions,
}: Props) {
    const { t } = useTranslation();
    const [open, setOpen] = useState(false);

    const minutesLabel = (
        options: readonly MonitoringOption[],
        value: number,
    ) => options.find((option) => option.value === value)?.label ?? `${value}`;

    const describe = (key: FieldKey, value: boolean | number): string => {
        if (key === 'screenshotInterval') {
            return minutesLabel(screenshotIntervalOptions, value as number);
        }

        if (key === 'idleReminder') {
            return minutesLabel(idleReminderOptions, value as number);
        }

        return value ? t('misc.on') : t('misc.off');
    };

    const labels: Record<FieldKey, string> = {
        screenshotCapture: t('orgSettings.monitoring.fields.screenshotCapture'),
        blurScreenshots: t('orgSettings.monitoring.fields.blurScreenshots'),
        screenshotInterval: t(
            'orgSettings.monitoring.fields.screenshotInterval',
        ),
        idleReminder: t('orgSettings.monitoring.fields.idleReminder'),
        usbMonitoring: t('orgSettings.monitoring.fields.usbMonitoring'),
        gitRemoteMonitoring: t(
            'orgSettings.monitoring.fields.gitRemoteMonitoring',
        ),
    };

    const entries = (Object.keys(labels) as FieldKey[])
        .filter((key) => overrides[key] !== null)
        .map((key) => ({
            key,
            label: labels[key],
            from: describe(key, effective[key]),
            to: describe(key, inherited[key]),
            changes: effective[key] !== inherited[key],
        }));

    if (entries.length === 0) {
        return null;
    }

    return (
        <>
            <Button
                type="button"
                variant="ghost"
                size="sm"
                className="text-destructive"
                onClick={() => setOpen(true)}
            >
                {t('misc.clearOverrides')}{' '}
            </Button>

            <Sheet open={open} onOpenChange={setOpen}>
                <SheetContent className="flex w-full flex-col gap-0 p-0 sm:max-w-md">
                    <SheetHeader className="p-6">
                        <SheetTitle className="wrap-anywhere">
                            {title}
                        </SheetTitle>
                        <SheetDescription>
                            {t(
                                'orgSettings.monitoring.clearOverridesDescription',
                            )}
                        </SheetDescription>
                    </SheetHeader>

                    <SheetBody>
                        <ul className="divide-y rounded-md border text-sm">
                            {entries.map((entry) => (
                                <li key={entry.key} className="px-3 py-2">
                                    <p className="font-medium">{entry.label}</p>
                                    {entry.changes ? (
                                        <p className="text-muted-foreground">
                                            {entry.from} → {entry.to}
                                        </p>
                                    ) : (
                                        <p className="text-muted-foreground">
                                            {t(
                                                'orgSettings.monitoring.unchangedNotPinned',
                                                { value: entry.from },
                                            )}
                                        </p>
                                    )}
                                </li>
                            ))}
                        </ul>
                    </SheetBody>

                    <SheetFooter>
                        <Button
                            type="button"
                            variant="outline-neutral"
                            onClick={() => setOpen(false)}
                        >
                            {t('common.cancel')}{' '}
                        </Button>

                        <Button
                            type="button"
                            variant="danger"
                            onClick={() =>
                                router.delete(destroyUrl, {
                                    preserveScroll: true,
                                    onSuccess: () => setOpen(false),
                                })
                            }
                        >
                            {t('misc.clearOverrides')}{' '}
                        </Button>
                    </SheetFooter>
                </SheetContent>
            </Sheet>
        </>
    );
}
