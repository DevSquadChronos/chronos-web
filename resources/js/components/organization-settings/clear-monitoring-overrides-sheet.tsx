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

        return value ? t('On') : t('Off');
    };

    const labels: Record<FieldKey, string> = {
        screenshotCapture: t('Screenshot capture'),
        blurScreenshots: t('Blur screenshots'),
        screenshotInterval: t('Screenshot interval'),
        idleReminder: t('Idle reminder after'),
        usbMonitoring: t('USB device monitoring'),
        gitRemoteMonitoring: t('Git remote monitoring'),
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
                {t('Clear overrides')}{' '}
            </Button>

            <Sheet open={open} onOpenChange={setOpen}>
                <SheetContent className="flex w-full flex-col gap-0 p-0 sm:max-w-md">
                    <SheetHeader className="p-6">
                        <SheetTitle className="wrap-anywhere">
                            {title}
                        </SheetTitle>
                        <SheetDescription>
                            {t(
                                'Removing these overrides cannot be undone — the values below are not kept. Each setting will go back to being inherited.',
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
                                                '{{value}} — unchanged, but no longer pinned',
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
                            {t('Cancel')}{' '}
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
                            {t('Clear overrides')}{' '}
                        </Button>
                    </SheetFooter>
                </SheetContent>
            </Sheet>
        </>
    );
}
