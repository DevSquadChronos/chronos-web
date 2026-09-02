import { router } from '@inertiajs/react';
import { useState } from 'react';
import { Button } from '@/components/ui/button';
import {
    Dialog,
    DialogClose,
    DialogContent,
    DialogDescription,
    DialogFooter,
    DialogTitle,
    DialogTrigger,
} from '@/components/ui/dialog';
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

export default function ClearMonitoringOverridesDialog({
    title,
    destroyUrl,
    effective,
    inherited,
    overrides,
    screenshotIntervalOptions,
    idleReminderOptions,
}: Props) {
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

        return value ? 'On' : 'Off';
    };

    const labels: Record<FieldKey, string> = {
        screenshotCapture: 'Screenshot capture',
        blurScreenshots: 'Blur screenshots',
        screenshotInterval: 'Screenshot interval',
        idleReminder: 'Idle reminder after',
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
        <Dialog open={open} onOpenChange={setOpen}>
            <DialogTrigger asChild>
                <Button variant="ghost" size="sm" className="text-destructive">
                    Clear overrides
                </Button>
            </DialogTrigger>

            <DialogContent className="max-h-[calc(100dvh-2rem)] overflow-y-auto">
                <DialogTitle className="pr-6 leading-snug wrap-anywhere">
                    {title}
                </DialogTitle>

                <DialogDescription>
                    Removing these overrides cannot be undone — the values below
                    are not kept. Each setting will go back to being inherited.
                </DialogDescription>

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
                                    {entry.from} — unchanged, but no longer
                                    pinned
                                </p>
                            )}
                        </li>
                    ))}
                </ul>

                <DialogFooter className="gap-2">
                    <DialogClose asChild>
                        <Button variant="ghost">Cancel</Button>
                    </DialogClose>

                    <Button
                        variant="destructive"
                        onClick={() =>
                            router.delete(destroyUrl, {
                                preserveScroll: true,
                                onSuccess: () => setOpen(false),
                            })
                        }
                    >
                        Clear overrides
                    </Button>
                </DialogFooter>
            </DialogContent>
        </Dialog>
    );
}
