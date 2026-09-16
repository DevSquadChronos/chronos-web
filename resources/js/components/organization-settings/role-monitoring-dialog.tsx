import { useForm } from '@inertiajs/react';
import { useState } from 'react';
import { Button } from '@/components/ui/button';
import {
    Dialog,
    DialogContent,
    DialogDescription,
    DialogFooter,
    DialogTitle,
    DialogTrigger,
} from '@/components/ui/dialog';
import { Label } from '@/components/ui/label';
import {
    Select,
    SelectContent,
    SelectItem,
    SelectTrigger,
    SelectValue,
} from '@/components/ui/select';
import { Spinner } from '@/components/ui/spinner';
import { update as updateRoleMonitoring } from '@/routes/monitoring/roles';
import type {
    EffectiveMonitoring,
    MonitoringOption,
    RoleMonitoring,
} from '@/types/monitoring';

const INHERIT = 'inherit';

type Props = {
    readonly organizationSlug: string;
    readonly organizationSettings: EffectiveMonitoring;
    readonly role: RoleMonitoring;
    readonly screenshotIntervalOptions: readonly MonitoringOption[];
    readonly idleReminderOptions: readonly MonitoringOption[];
};

function toFormValue(value: boolean | number | null): string {
    return value === null ? INHERIT : String(value);
}

function toBoolean(value: string): boolean | null {
    return value === INHERIT ? null : value === 'true';
}

function toNumber(value: string): number | null {
    return value === INHERIT ? null : Number(value);
}

function onOff(value: boolean): string {
    return value ? 'On' : 'Off';
}

export default function RoleMonitoringDialog({
    organizationSlug,
    organizationSettings,
    role,
    screenshotIntervalOptions,
    idleReminderOptions,
}: Props) {
    const [open, setOpen] = useState(false);

    const { data, setData, transform, put, processing, errors, reset } =
        useForm({
            screenshot_capture: toFormValue(role.overrides.screenshotCapture),
            blur_screenshots: toFormValue(role.overrides.blurScreenshots),
            screenshot_interval_minutes: toFormValue(
                role.overrides.screenshotInterval,
            ),
            idle_reminder_minutes: toFormValue(role.overrides.idleReminder),
        });

    const inheritedLabel = (option: MonitoringOption[], value: number) =>
        option.find((item) => item.value === value)?.label ?? String(value);

    return (
        <Dialog
            open={open}
            onOpenChange={(next) => {
                setOpen(next);

                if (next) {
                    setData({
                        screenshot_capture: toFormValue(
                            role.overrides.screenshotCapture,
                        ),
                        blur_screenshots: toFormValue(
                            role.overrides.blurScreenshots,
                        ),
                        screenshot_interval_minutes: toFormValue(
                            role.overrides.screenshotInterval,
                        ),
                        idle_reminder_minutes: toFormValue(
                            role.overrides.idleReminder,
                        ),
                    });
                } else {
                    reset();
                }
            }}
        >
            <DialogTrigger asChild>
                <Button variant="outline" size="sm">
                    Edit
                </Button>
            </DialogTrigger>

            <DialogContent className="max-h-[calc(100dvh-2rem)] overflow-y-auto">
                <DialogTitle className="pr-6 leading-snug wrap-anywhere">
                    Monitoring for {role.name}
                </DialogTitle>

                <DialogDescription>
                    Each setting either takes a value for this role or inherits
                    the organization default. Inherited settings follow the
                    organization when it changes.
                </DialogDescription>

                <form
                    className="space-y-4 pt-2"
                    onSubmit={(event) => {
                        event.preventDefault();

                        transform((form) => ({
                            screenshot_capture: toBoolean(
                                form.screenshot_capture,
                            ),
                            blur_screenshots: toBoolean(form.blur_screenshots),
                            screenshot_interval_minutes: toNumber(
                                form.screenshot_interval_minutes,
                            ),
                            idle_reminder_minutes: toNumber(
                                form.idle_reminder_minutes,
                            ),
                        }));

                        put(
                            updateRoleMonitoring.url({
                                organization: organizationSlug,
                                role: role.id,
                            }),
                            {
                                preserveScroll: true,
                                onSuccess: () => setOpen(false),
                            },
                        );
                    }}
                >
                    <div className="grid gap-2">
                        <Label htmlFor={`capture-${role.id}`}>
                            Screenshot capture
                        </Label>
                        <Select
                            value={data.screenshot_capture}
                            onValueChange={(value) =>
                                setData('screenshot_capture', value)
                            }
                        >
                            <SelectTrigger
                                id={`capture-${role.id}`}
                                className="w-full"
                                aria-invalid={!!errors.screenshot_capture}
                            >
                                <SelectValue />
                            </SelectTrigger>
                            <SelectContent>
                                <SelectItem value={INHERIT}>
                                    Inherit from organization (
                                    {onOff(
                                        organizationSettings.screenshotCapture,
                                    )}
                                    )
                                </SelectItem>
                                <SelectItem value="true">On</SelectItem>
                                <SelectItem value="false">Off</SelectItem>
                            </SelectContent>
                        </Select>
                    </div>

                    <div className="grid gap-2">
                        <Label htmlFor={`blur-${role.id}`}>
                            Blur screenshots
                        </Label>
                        <Select
                            value={data.blur_screenshots}
                            onValueChange={(value) =>
                                setData('blur_screenshots', value)
                            }
                        >
                            <SelectTrigger
                                id={`blur-${role.id}`}
                                className="w-full"
                                aria-invalid={!!errors.blur_screenshots}
                            >
                                <SelectValue />
                            </SelectTrigger>
                            <SelectContent>
                                <SelectItem value={INHERIT}>
                                    Inherit from organization (
                                    {onOff(
                                        organizationSettings.blurScreenshots,
                                    )}
                                    )
                                </SelectItem>
                                <SelectItem value="true">On</SelectItem>
                                <SelectItem value="false">Off</SelectItem>
                            </SelectContent>
                        </Select>
                    </div>

                    <div className="grid gap-2">
                        <Label htmlFor={`interval-${role.id}`}>
                            Screenshot interval
                        </Label>
                        <Select
                            value={data.screenshot_interval_minutes}
                            onValueChange={(value) =>
                                setData('screenshot_interval_minutes', value)
                            }
                        >
                            <SelectTrigger
                                id={`interval-${role.id}`}
                                className="w-full"
                                aria-invalid={
                                    !!errors.screenshot_interval_minutes
                                }
                            >
                                <SelectValue />
                            </SelectTrigger>
                            <SelectContent>
                                <SelectItem value={INHERIT}>
                                    Inherit from organization (
                                    {inheritedLabel(
                                        [...screenshotIntervalOptions],
                                        organizationSettings.screenshotInterval,
                                    )}
                                    )
                                </SelectItem>
                                {screenshotIntervalOptions.map((option) => (
                                    <SelectItem
                                        key={option.value}
                                        value={String(option.value)}
                                    >
                                        {option.label}
                                    </SelectItem>
                                ))}
                            </SelectContent>
                        </Select>
                    </div>

                    <div className="grid gap-2">
                        <Label htmlFor={`idle-${role.id}`}>
                            Idle reminder after
                        </Label>
                        <Select
                            value={data.idle_reminder_minutes}
                            onValueChange={(value) =>
                                setData('idle_reminder_minutes', value)
                            }
                        >
                            <SelectTrigger
                                id={`idle-${role.id}`}
                                className="w-full"
                                aria-invalid={!!errors.idle_reminder_minutes}
                            >
                                <SelectValue />
                            </SelectTrigger>
                            <SelectContent>
                                <SelectItem value={INHERIT}>
                                    Inherit from organization (
                                    {inheritedLabel(
                                        [...idleReminderOptions],
                                        organizationSettings.idleReminder,
                                    )}
                                    )
                                </SelectItem>
                                {idleReminderOptions.map((option) => (
                                    <SelectItem
                                        key={option.value}
                                        value={String(option.value)}
                                    >
                                        {option.label}
                                    </SelectItem>
                                ))}
                            </SelectContent>
                        </Select>
                    </div>

                    <DialogFooter className="gap-2 pt-2">
                        <Button type="submit" disabled={processing}>
                            {processing && <Spinner />}
                            Save
                        </Button>
                    </DialogFooter>
                </form>
            </DialogContent>
        </Dialog>
    );
}
