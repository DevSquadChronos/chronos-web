import { useForm } from '@inertiajs/react';
import { SlidersHorizontal } from 'lucide-react';
import { useState } from 'react';
import { useTranslation } from 'react-i18next';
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

export default function RoleMonitoringSheet({
    organizationSlug,
    organizationSettings,
    role,
    screenshotIntervalOptions,
    idleReminderOptions,
}: Props) {
    const { t } = useTranslation();
    const onOffLabel = (value: boolean): string =>
        value ? t('misc.on') : t('misc.off');
    const [open, setOpen] = useState(false);

    const { data, setData, transform, put, processing, errors, reset } =
        useForm({
            screenshot_capture: toFormValue(role.overrides.screenshotCapture),
            blur_screenshots: toFormValue(role.overrides.blurScreenshots),
            screenshot_interval_minutes: toFormValue(
                role.overrides.screenshotInterval,
            ),
            idle_reminder_minutes: toFormValue(role.overrides.idleReminder),
            usb_monitoring: toFormValue(role.overrides.usbMonitoring),
            git_remote_monitoring: toFormValue(
                role.overrides.gitRemoteMonitoring,
            ),
        });

    const inheritedLabel = (option: MonitoringOption[], value: number) =>
        option.find((item) => item.value === value)?.label ?? String(value);

    function handleOpenChange(next: boolean) {
        setOpen(next);

        if (next) {
            setData({
                screenshot_capture: toFormValue(
                    role.overrides.screenshotCapture,
                ),
                blur_screenshots: toFormValue(role.overrides.blurScreenshots),
                screenshot_interval_minutes: toFormValue(
                    role.overrides.screenshotInterval,
                ),
                idle_reminder_minutes: toFormValue(role.overrides.idleReminder),
                usb_monitoring: toFormValue(role.overrides.usbMonitoring),
                git_remote_monitoring: toFormValue(
                    role.overrides.gitRemoteMonitoring,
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
                {t('misc.customize')}
            </Button>

            <Sheet open={open} onOpenChange={handleOpenChange}>
                <SheetContent className="flex w-full flex-col gap-0 p-0 sm:max-w-md">
                    <SheetHeader className="p-6">
                        <SheetTitle className="wrap-anywhere">
                            {t('orgSettings.monitoring.sheetTitle', {
                                name: role.name,
                            })}
                        </SheetTitle>
                        <SheetDescription>
                            {t('orgSettings.monitoring.roleSheetDescription')}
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
                        <SheetBody>
                            <div className="grid gap-2">
                                <Label htmlFor={`capture-${role.id}`}>
                                    {t(
                                        'orgSettings.monitoring.fields.screenshotCapture',
                                    )}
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
                                        aria-invalid={
                                            !!errors.screenshot_capture
                                        }
                                    >
                                        <SelectValue />
                                    </SelectTrigger>
                                    <SelectContent>
                                        <SelectItem value={INHERIT}>
                                            {t(
                                                'orgSettings.monitoring.inheritFromOrganization',
                                                {
                                                    value: onOffLabel(
                                                        organizationSettings.screenshotCapture,
                                                    ),
                                                },
                                            )}
                                        </SelectItem>
                                        <SelectItem value="true">
                                            {t('misc.on')}
                                        </SelectItem>
                                        <SelectItem value="false">
                                            {t('misc.off')}
                                        </SelectItem>
                                    </SelectContent>
                                </Select>
                            </div>

                            <div className="grid gap-2">
                                <Label htmlFor={`blur-${role.id}`}>
                                    {t(
                                        'orgSettings.monitoring.fields.blurScreenshots',
                                    )}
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
                                            {t(
                                                'orgSettings.monitoring.inheritFromOrganization',
                                                {
                                                    value: onOffLabel(
                                                        organizationSettings.blurScreenshots,
                                                    ),
                                                },
                                            )}
                                        </SelectItem>
                                        <SelectItem value="true">
                                            {t('misc.on')}
                                        </SelectItem>
                                        <SelectItem value="false">
                                            {t('misc.off')}
                                        </SelectItem>
                                    </SelectContent>
                                </Select>
                            </div>

                            <div className="grid gap-2">
                                <Label htmlFor={`interval-${role.id}`}>
                                    {t(
                                        'orgSettings.monitoring.fields.screenshotInterval',
                                    )}
                                </Label>
                                <Select
                                    value={data.screenshot_interval_minutes}
                                    onValueChange={(value) =>
                                        setData(
                                            'screenshot_interval_minutes',
                                            value,
                                        )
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
                                            {t(
                                                'orgSettings.monitoring.inheritFromOrganization',
                                                {
                                                    value: inheritedLabel(
                                                        [
                                                            ...screenshotIntervalOptions,
                                                        ],
                                                        organizationSettings.screenshotInterval,
                                                    ),
                                                },
                                            )}
                                        </SelectItem>
                                        {screenshotIntervalOptions.map(
                                            (option) => (
                                                <SelectItem
                                                    key={option.value}
                                                    value={String(option.value)}
                                                >
                                                    {option.label}
                                                </SelectItem>
                                            ),
                                        )}
                                    </SelectContent>
                                </Select>
                            </div>

                            <div className="grid gap-2">
                                <Label htmlFor={`idle-${role.id}`}>
                                    {t(
                                        'orgSettings.monitoring.fields.idleReminder',
                                    )}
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
                                        aria-invalid={
                                            !!errors.idle_reminder_minutes
                                        }
                                    >
                                        <SelectValue />
                                    </SelectTrigger>
                                    <SelectContent>
                                        <SelectItem value={INHERIT}>
                                            {t(
                                                'orgSettings.monitoring.inheritFromOrganization',
                                                {
                                                    value: inheritedLabel(
                                                        [
                                                            ...idleReminderOptions,
                                                        ],
                                                        organizationSettings.idleReminder,
                                                    ),
                                                },
                                            )}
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

                            <div className="grid gap-2">
                                <Label htmlFor={`usb-${role.id}`}>
                                    {t(
                                        'orgSettings.monitoring.fields.usbMonitoring',
                                    )}
                                </Label>
                                <Select
                                    value={data.usb_monitoring}
                                    onValueChange={(value) =>
                                        setData('usb_monitoring', value)
                                    }
                                >
                                    <SelectTrigger
                                        id={`usb-${role.id}`}
                                        className="w-full"
                                        aria-invalid={!!errors.usb_monitoring}
                                    >
                                        <SelectValue />
                                    </SelectTrigger>
                                    <SelectContent>
                                        <SelectItem value={INHERIT}>
                                            {t(
                                                'orgSettings.monitoring.inheritFromOrganization',
                                                {
                                                    value: onOffLabel(
                                                        organizationSettings.usbMonitoring,
                                                    ),
                                                },
                                            )}
                                        </SelectItem>
                                        <SelectItem value="true">
                                            {t('misc.on')}
                                        </SelectItem>
                                        <SelectItem value="false">
                                            {t('misc.off')}
                                        </SelectItem>
                                    </SelectContent>
                                </Select>
                            </div>

                            <div className="grid gap-2">
                                <Label htmlFor={`git-${role.id}`}>
                                    {t(
                                        'orgSettings.monitoring.fields.gitRemoteMonitoring',
                                    )}
                                </Label>
                                <Select
                                    value={data.git_remote_monitoring}
                                    onValueChange={(value) =>
                                        setData('git_remote_monitoring', value)
                                    }
                                >
                                    <SelectTrigger
                                        id={`git-${role.id}`}
                                        className="w-full"
                                        aria-invalid={
                                            !!errors.git_remote_monitoring
                                        }
                                    >
                                        <SelectValue />
                                    </SelectTrigger>
                                    <SelectContent>
                                        <SelectItem value={INHERIT}>
                                            {t(
                                                'orgSettings.monitoring.inheritFromOrganization',
                                                {
                                                    value: onOffLabel(
                                                        organizationSettings.gitRemoteMonitoring,
                                                    ),
                                                },
                                            )}
                                        </SelectItem>
                                        <SelectItem value="true">
                                            {t('misc.on')}
                                        </SelectItem>
                                        <SelectItem value="false">
                                            {t('misc.off')}
                                        </SelectItem>
                                    </SelectContent>
                                </Select>
                            </div>
                        </SheetBody>

                        <SheetFooter>
                            <Button
                                type="button"
                                variant="outline-neutral"
                                onClick={() => setOpen(false)}
                            >
                                {t('common.cancel')}{' '}
                            </Button>
                            <Button type="submit" disabled={processing}>
                                {processing && <Spinner />}
                                {t('common.save')}{' '}
                            </Button>
                        </SheetFooter>
                    </form>
                </SheetContent>
            </Sheet>
        </>
    );
}
