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
import { update as updateMemberMonitoring } from '@/routes/monitoring/members';
import type {
    MemberMonitoringRow,
    MonitoringLayer,
    MonitoringOption,
} from '@/types/monitoring';

const INHERIT = 'inherit';

type Props = {
    readonly organizationSlug: string;
    readonly member: MemberMonitoringRow;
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

export default function MemberMonitoringDialog({
    organizationSlug,
    member,
    screenshotIntervalOptions,
    idleReminderOptions,
}: Props) {
    const [open, setOpen] = useState(false);

    const { data, setData, transform, put, processing, errors, reset } =
        useForm({
            screenshot_capture: toFormValue(member.overrides.screenshotCapture),
            blur_screenshots: toFormValue(member.overrides.blurScreenshots),
            screenshot_interval_minutes: toFormValue(
                member.overrides.screenshotInterval,
            ),
            idle_reminder_minutes: toFormValue(member.overrides.idleReminder),
        });

    const layerName = (layer: MonitoringLayer) =>
        layer === 'role' && member.roleName ? member.roleName : 'organization';

    const optionLabel = (options: readonly MonitoringOption[], value: number) =>
        options.find((item) => item.value === value)?.label ?? String(value);

    const booleanOptions = [
        { value: 'true', label: 'On' },
        { value: 'false', label: 'Off' },
    ];

    const fields = [
        {
            key: 'screenshot_capture' as const,
            label: 'Screenshot capture',
            inheritedFrom: member.inheritedFrom.screenshotCapture,
            inheritedLabel: member.inherited.screenshotCapture ? 'On' : 'Off',
            options: booleanOptions,
        },
        {
            key: 'blur_screenshots' as const,
            label: 'Blur screenshots',
            inheritedFrom: member.inheritedFrom.blurScreenshots,
            inheritedLabel: member.inherited.blurScreenshots ? 'On' : 'Off',
            options: booleanOptions,
        },
        {
            key: 'screenshot_interval_minutes' as const,
            label: 'Screenshot interval',
            inheritedFrom: member.inheritedFrom.screenshotInterval,
            inheritedLabel: optionLabel(
                screenshotIntervalOptions,
                member.inherited.screenshotInterval,
            ),
            options: screenshotIntervalOptions.map((option) => ({
                value: String(option.value),
                label: option.label,
            })),
        },
        {
            key: 'idle_reminder_minutes' as const,
            label: 'Idle reminder after',
            inheritedFrom: member.inheritedFrom.idleReminder,
            inheritedLabel: optionLabel(
                idleReminderOptions,
                member.inherited.idleReminder,
            ),
            options: idleReminderOptions.map((option) => ({
                value: String(option.value),
                label: option.label,
            })),
        },
    ];

    return (
        <Dialog
            open={open}
            onOpenChange={(next) => {
                setOpen(next);

                if (next) {
                    setData({
                        screenshot_capture: toFormValue(
                            member.overrides.screenshotCapture,
                        ),
                        blur_screenshots: toFormValue(
                            member.overrides.blurScreenshots,
                        ),
                        screenshot_interval_minutes: toFormValue(
                            member.overrides.screenshotInterval,
                        ),
                        idle_reminder_minutes: toFormValue(
                            member.overrides.idleReminder,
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
                    Monitoring for {member.name}
                </DialogTitle>

                <DialogDescription>
                    Each setting either takes a value for this member alone or
                    inherits it. Inherited settings follow their role, then the
                    organization.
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
                            updateMemberMonitoring.url({
                                organization: organizationSlug,
                                user: member.id,
                            }),
                            {
                                preserveScroll: true,
                                onSuccess: () => setOpen(false),
                            },
                        );
                    }}
                >
                    {fields.map((field) => (
                        <div key={field.key} className="grid gap-2">
                            <Label htmlFor={`${field.key}-${member.id}`}>
                                {field.label}
                            </Label>
                            <Select
                                value={data[field.key]}
                                onValueChange={(value) =>
                                    setData(field.key, value)
                                }
                            >
                                <SelectTrigger
                                    id={`${field.key}-${member.id}`}
                                    className="w-full"
                                    aria-invalid={!!errors[field.key]}
                                >
                                    <SelectValue />
                                </SelectTrigger>
                                <SelectContent>
                                    <SelectItem value={INHERIT}>
                                        Inherit from{' '}
                                        {layerName(field.inheritedFrom)} (
                                        {field.inheritedLabel})
                                    </SelectItem>
                                    {field.options.map((option) => (
                                        <SelectItem
                                            key={option.value}
                                            value={option.value}
                                        >
                                            {option.label}
                                        </SelectItem>
                                    ))}
                                </SelectContent>
                            </Select>
                        </div>
                    ))}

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
