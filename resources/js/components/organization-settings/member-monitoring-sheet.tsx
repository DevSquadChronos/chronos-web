import { useForm } from '@inertiajs/react';
import { SlidersHorizontal } from 'lucide-react';
import { useState } from 'react';
import { Button } from '@/components/ui/button';
import { Label } from '@/components/ui/label';
import {
    Select,
    SelectContent,
    SelectItem,
    SelectTrigger,
    SelectValue,
} from '@/components/ui/select';
import {
    Sheet,
    SheetBody,
    SheetContent,
    SheetDescription,
    SheetFooter,
    SheetHeader,
    SheetTitle,
} from '@/components/ui/sheet';
import { Spinner } from '@/components/ui/spinner';
import UserAvatar from '@/components/user-avatar';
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

export default function MemberMonitoringSheet({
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
            usb_monitoring: toFormValue(member.overrides.usbMonitoring),
            git_remote_monitoring: toFormValue(
                member.overrides.gitRemoteMonitoring,
            ),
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
        {
            key: 'usb_monitoring' as const,
            label: 'USB device monitoring',
            inheritedFrom: member.inheritedFrom.usbMonitoring,
            inheritedLabel: member.inherited.usbMonitoring ? 'On' : 'Off',
            options: booleanOptions,
        },
        {
            key: 'git_remote_monitoring' as const,
            label: 'Git remote monitoring',
            inheritedFrom: member.inheritedFrom.gitRemoteMonitoring,
            inheritedLabel: member.inherited.gitRemoteMonitoring ? 'On' : 'Off',
            options: booleanOptions,
        },
    ];

    function handleOpenChange(next: boolean) {
        setOpen(next);

        if (next) {
            setData({
                screenshot_capture: toFormValue(
                    member.overrides.screenshotCapture,
                ),
                blur_screenshots: toFormValue(member.overrides.blurScreenshots),
                screenshot_interval_minutes: toFormValue(
                    member.overrides.screenshotInterval,
                ),
                idle_reminder_minutes: toFormValue(
                    member.overrides.idleReminder,
                ),
                usb_monitoring: toFormValue(member.overrides.usbMonitoring),
                git_remote_monitoring: toFormValue(
                    member.overrides.gitRemoteMonitoring,
                ),
            });
        } else {
            reset();
        }
    }

    return (
        <>
            <Button
                type="button"
                variant="outline"
                size="sm"
                onClick={() => setOpen(true)}
            >
                <SlidersHorizontal />
                Customize
            </Button>

            <Sheet open={open} onOpenChange={handleOpenChange}>
                <SheetContent className="flex w-full flex-col gap-0 p-0 sm:max-w-md">
                    <SheetHeader className="p-6">
                        <div className="flex items-center gap-3">
                            <UserAvatar user={member} />
                            <SheetTitle className="wrap-anywhere">
                                Monitoring for {member.name}
                            </SheetTitle>
                        </div>
                        <SheetDescription>
                            Each setting either takes a value for this member
                            alone or inherits it. Inherited settings follow
                            their role, then the organization.
                        </SheetDescription>
                    </SheetHeader>

                    <form
                        className="flex min-h-0 flex-1 flex-col"
                        onSubmit={(event) => {
                            event.preventDefault();

                            transform((form) => ({
                                screenshot_capture: toBoolean(
                                    form.screenshot_capture,
                                ),
                                blur_screenshots: toBoolean(
                                    form.blur_screenshots,
                                ),
                                screenshot_interval_minutes: toNumber(
                                    form.screenshot_interval_minutes,
                                ),
                                idle_reminder_minutes: toNumber(
                                    form.idle_reminder_minutes,
                                ),
                                usb_monitoring: toBoolean(form.usb_monitoring),
                                git_remote_monitoring: toBoolean(
                                    form.git_remote_monitoring,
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
                        <SheetBody>
                            {fields.map((field) => (
                                <div key={field.key} className="grid gap-2">
                                    <Label
                                        htmlFor={`${field.key}-${member.id}`}
                                    >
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
                                                {layerName(field.inheritedFrom)}{' '}
                                                ({field.inheritedLabel})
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
                        </SheetBody>

                        <SheetFooter>
                            <Button
                                type="button"
                                variant="outline-neutral"
                                onClick={() => setOpen(false)}
                            >
                                Cancel
                            </Button>
                            <Button type="submit" disabled={processing}>
                                {processing && <Spinner />}
                                Save
                            </Button>
                        </SheetFooter>
                    </form>
                </SheetContent>
            </Sheet>
        </>
    );
}
