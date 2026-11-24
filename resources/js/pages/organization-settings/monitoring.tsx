import { Head, useForm, usePage } from '@inertiajs/react';
import { useTranslation } from 'react-i18next';
import Heading from '@/components/heading';
import InputError from '@/components/input-error';
import ClearMonitoringOverridesSheet from '@/components/organization-settings/clear-monitoring-overrides-sheet';
import MemberMonitoringSheet from '@/components/organization-settings/member-monitoring-sheet';
import RoleMonitoringSheet from '@/components/organization-settings/role-monitoring-sheet';
import PaginationFooter from '@/components/pagination-footer';
import { Badge } from '@/components/ui/badge';
import { Button } from '@/components/ui/button';
import { Card, CardContent } from '@/components/ui/card';
import { Input } from '@/components/ui/input';
import { Label } from '@/components/ui/label';
import {
    Select,
    SelectContent,
    SelectItem,
    SelectTrigger,
    SelectValue,
} from '@/components/ui/select';
import { Separator } from '@/components/ui/separator';
import { Spinner } from '@/components/ui/spinner';
import { Switch } from '@/components/ui/switch';
import { Tabs, TabsContent, TabsList, TabsTrigger } from '@/components/ui/tabs';
import UserAvatar from '@/components/user-avatar';
import { useDebouncedValue } from '@/hooks/use-debounced-value';
import { updateQuery } from '@/lib/query-string';
import { update } from '@/routes/monitoring';
import { destroy as destroyMemberMonitoring } from '@/routes/monitoring/members';
import { destroy as destroyRoleMonitoring } from '@/routes/monitoring/roles';
import type { Organization } from '@/types';
import type {
    EffectiveMonitoring,
    MemberMonitoringRow,
    MonitoringOption,
    RoleMonitoring,
} from '@/types/monitoring';
import type { Paginator } from '@/types/pagination';

type MonitoringSection = 'organization' | 'role' | 'person';

const SECTIONS: readonly { value: MonitoringSection; labelKey: string }[] = [
    {
        value: 'organization',
        labelKey: 'orgSettings.monitoring.tabs.organization',
    },
    { value: 'role', labelKey: 'orgSettings.monitoring.tabs.role' },
    { value: 'person', labelKey: 'orgSettings.monitoring.tabs.person' },
];

type Props = {
    readonly settings: {
        screenshotCapture: boolean;
        blurScreenshots: boolean;
        screenshotInterval: number;
        idleReminder: number;
        usbMonitoring: boolean;
        gitRemoteMonitoring: boolean;
        membersCanDeleteScreenshots: boolean;
    };
    readonly roles: readonly RoleMonitoring[];
    readonly members: Paginator<MemberMonitoringRow>;
    readonly membersFilters: { search: string | null };
    readonly section: MonitoringSection;
    readonly screenshotIntervalOptions: readonly MonitoringOption[];
    readonly idleReminderOptions: readonly MonitoringOption[];
};

type PageProps = {
    organizations: Organization[];
    currentOrganizationId: number | null;
};

export default function Monitoring({
    settings,
    roles,
    members,
    membersFilters,
    section,
    screenshotIntervalOptions,
    idleReminderOptions,
}: Props) {
    const { t } = useTranslation();
    const { organizations, currentOrganizationId } = usePage<PageProps>().props;
    const currentOrganization = organizations.find(
        (organization) => organization.id === currentOrganizationId,
    );

    const [memberSearch, setMemberSearch] = useDebouncedValue(
        membersFilters.search ?? '',
        (value) =>
            updateQuery(
                { membersSearch: value || null },
                'membersPage',
                ['members', 'membersFilters'],
                { preserveUrl: true },
            ),
    );

    function setSection(value: string) {
        updateQuery({ section: value }, null, [
            'section',
            'members',
            'membersFilters',
        ]);
    }

    const { data, setData, put, processing, errors } = useForm({
        screenshot_capture: settings.screenshotCapture,
        blur_screenshots: settings.blurScreenshots,
        screenshot_interval_minutes: settings.screenshotInterval,
        idle_reminder_minutes: settings.idleReminder,
        usb_monitoring: settings.usbMonitoring,
        git_remote_monitoring: settings.gitRemoteMonitoring,
        members_can_delete_screenshots: settings.membersCanDeleteScreenshots,
    });

    if (!currentOrganization) {
        return null;
    }

    const captureIsOff = !data.screenshot_capture;

    function describeMonitoring(effective: EffectiveMonitoring): string {
        return [
            effective.screenshotCapture
                ? t('orgSettings.monitoring.summary.captureOn')
                : t('orgSettings.monitoring.summary.captureOff'),
            effective.blurScreenshots
                ? t('orgSettings.monitoring.summary.blurOn')
                : t('orgSettings.monitoring.summary.blurOff'),
            t('orgSettings.monitoring.summary.every', {
                minutes: effective.screenshotInterval,
            }),
            t('orgSettings.monitoring.summary.idleAfter', {
                minutes: effective.idleReminder,
            }),
            effective.usbMonitoring
                ? t('orgSettings.monitoring.summary.usbOn')
                : t('orgSettings.monitoring.summary.usbOff'),
            effective.gitRemoteMonitoring
                ? t('orgSettings.monitoring.summary.gitOn')
                : t('orgSettings.monitoring.summary.gitOff'),
        ].join(' · ');
    }

    return (
        <>
            <Head title={t('orgSettings.monitoring.pageTitle')} />

            <Tabs
                value={section}
                onValueChange={setSection}
                orientation="vertical"
                className="flex-col items-stretch gap-6 md:flex-row md:items-start"
            >
                <TabsList
                    aria-label={t('orgSettings.monitoring.sectionsLabel')}
                    variant="line"
                    className="w-full shrink-0 md:w-48"
                >
                    {SECTIONS.map((entry) => (
                        <TabsTrigger key={entry.value} value={entry.value}>
                            {t(entry.labelKey)}
                        </TabsTrigger>
                    ))}
                </TabsList>

                <TabsContent value="organization" className="min-w-0">
                    <form
                        className="space-y-4"
                        onSubmit={(event) => {
                            event.preventDefault();

                            put(
                                update.url({
                                    organization: currentOrganization.slug,
                                }),
                                { preserveScroll: true },
                            );
                        }}
                    >
                        <Card>
                            <CardContent>
                                <div className="space-y-6">
                                    <Heading
                                        variant="small"
                                        title={t(
                                            'orgSettings.monitoring.tabs.organization',
                                        )}
                                    />

                                    <div className="flex items-start justify-between gap-4">
                                        <div className="space-y-0.5">
                                            <Label htmlFor="screenshot_capture">
                                                {t(
                                                    'orgSettings.monitoring.fields.screenshotCapture',
                                                )}{' '}
                                            </Label>
                                            <p className="text-sm text-muted-foreground">
                                                {t(
                                                    'orgSettings.monitoring.screenshotCaptureDescription',
                                                )}
                                            </p>
                                        </div>
                                        <Switch
                                            id="screenshot_capture"
                                            checked={data.screenshot_capture}
                                            onCheckedChange={(checked) =>
                                                setData(
                                                    'screenshot_capture',
                                                    checked,
                                                )
                                            }
                                        />
                                    </div>

                                    {captureIsOff && (
                                        <p
                                            className="rounded-md bg-muted p-3 text-sm text-muted-foreground"
                                            id="capture-off-explanation"
                                        >
                                            {t(
                                                'orgSettings.monitoring.captureOffNotice',
                                            )}
                                        </p>
                                    )}

                                    <div className="flex items-start justify-between gap-4">
                                        <div className="space-y-0.5">
                                            <Label htmlFor="blur_screenshots">
                                                {t(
                                                    'orgSettings.monitoring.fields.blurScreenshots',
                                                )}{' '}
                                            </Label>
                                            <p className="text-sm text-muted-foreground">
                                                {t(
                                                    'orgSettings.monitoring.blurDescription',
                                                )}
                                            </p>
                                        </div>
                                        <Switch
                                            id="blur_screenshots"
                                            checked={data.blur_screenshots}
                                            disabled={captureIsOff}
                                            aria-describedby={
                                                captureIsOff
                                                    ? 'capture-off-explanation'
                                                    : undefined
                                            }
                                            onCheckedChange={(checked) =>
                                                setData(
                                                    'blur_screenshots',
                                                    checked,
                                                )
                                            }
                                        />
                                    </div>

                                    <div className="grid gap-4 @min-[640px]:grid-cols-2">
                                        <div className="grid gap-2">
                                            <Label htmlFor="screenshot_interval_minutes">
                                                {t(
                                                    'orgSettings.monitoring.fields.screenshotInterval',
                                                )}{' '}
                                            </Label>
                                            <Select
                                                value={String(
                                                    data.screenshot_interval_minutes,
                                                )}
                                                disabled={captureIsOff}
                                                onValueChange={(value) =>
                                                    setData(
                                                        'screenshot_interval_minutes',
                                                        Number(value),
                                                    )
                                                }
                                            >
                                                <SelectTrigger
                                                    id="screenshot_interval_minutes"
                                                    className="w-full"
                                                    aria-invalid={
                                                        !!errors.screenshot_interval_minutes
                                                    }
                                                    aria-describedby={
                                                        captureIsOff
                                                            ? 'capture-off-explanation'
                                                            : undefined
                                                    }
                                                >
                                                    <SelectValue />
                                                </SelectTrigger>
                                                <SelectContent>
                                                    {screenshotIntervalOptions.map(
                                                        (option) => (
                                                            <SelectItem
                                                                key={
                                                                    option.value
                                                                }
                                                                value={String(
                                                                    option.value,
                                                                )}
                                                            >
                                                                {option.label}
                                                            </SelectItem>
                                                        ),
                                                    )}
                                                </SelectContent>
                                            </Select>
                                            <InputError
                                                message={
                                                    errors.screenshot_interval_minutes
                                                }
                                            />
                                        </div>

                                        <div className="grid gap-2">
                                            <Label htmlFor="idle_reminder_minutes">
                                                {t(
                                                    'orgSettings.monitoring.fields.idleReminder',
                                                )}{' '}
                                            </Label>
                                            <Select
                                                value={String(
                                                    data.idle_reminder_minutes,
                                                )}
                                                onValueChange={(value) =>
                                                    setData(
                                                        'idle_reminder_minutes',
                                                        Number(value),
                                                    )
                                                }
                                            >
                                                <SelectTrigger
                                                    id="idle_reminder_minutes"
                                                    className="w-full"
                                                    aria-invalid={
                                                        !!errors.idle_reminder_minutes
                                                    }
                                                >
                                                    <SelectValue />
                                                </SelectTrigger>
                                                <SelectContent>
                                                    {idleReminderOptions.map(
                                                        (option) => (
                                                            <SelectItem
                                                                key={
                                                                    option.value
                                                                }
                                                                value={String(
                                                                    option.value,
                                                                )}
                                                            >
                                                                {option.label}
                                                            </SelectItem>
                                                        ),
                                                    )}
                                                </SelectContent>
                                            </Select>
                                            <InputError
                                                message={
                                                    errors.idle_reminder_minutes
                                                }
                                            />
                                        </div>
                                    </div>

                                    <Separator />

                                    <div className="flex items-start justify-between gap-4">
                                        <div className="space-y-0.5">
                                            <Label htmlFor="usb_monitoring">
                                                {t(
                                                    'orgSettings.monitoring.fields.usbMonitoring',
                                                )}{' '}
                                            </Label>
                                            <p className="text-sm text-muted-foreground">
                                                {t(
                                                    'orgSettings.monitoring.usbDescription',
                                                )}
                                            </p>
                                        </div>
                                        <Switch
                                            id="usb_monitoring"
                                            checked={data.usb_monitoring}
                                            onCheckedChange={(checked) =>
                                                setData(
                                                    'usb_monitoring',
                                                    checked,
                                                )
                                            }
                                        />
                                    </div>

                                    <Separator />

                                    <div className="flex items-start justify-between gap-4">
                                        <div className="space-y-0.5">
                                            <Label htmlFor="git_remote_monitoring">
                                                {t(
                                                    'orgSettings.monitoring.fields.gitRemoteMonitoring',
                                                )}{' '}
                                            </Label>
                                            <p className="text-sm text-muted-foreground">
                                                {t(
                                                    'orgSettings.monitoring.gitRemoteDescription',
                                                )}
                                            </p>
                                        </div>
                                        <Switch
                                            id="git_remote_monitoring"
                                            checked={data.git_remote_monitoring}
                                            onCheckedChange={(checked) =>
                                                setData(
                                                    'git_remote_monitoring',
                                                    checked,
                                                )
                                            }
                                        />
                                    </div>

                                    <Separator />

                                    <div className="flex items-start justify-between gap-4">
                                        <div className="space-y-0.5">
                                            <Label htmlFor="members_can_delete_screenshots">
                                                {t(
                                                    'orgSettings.monitoring.membersCanDeleteLabel',
                                                )}{' '}
                                            </Label>
                                            <p className="text-sm text-muted-foreground">
                                                {t(
                                                    'orgSettings.monitoring.membersCanDeleteDescription',
                                                )}
                                            </p>
                                        </div>
                                        <Switch
                                            id="members_can_delete_screenshots"
                                            checked={
                                                data.members_can_delete_screenshots
                                            }
                                            onCheckedChange={(checked) =>
                                                setData(
                                                    'members_can_delete_screenshots',
                                                    checked,
                                                )
                                            }
                                        />
                                    </div>
                                </div>
                            </CardContent>
                        </Card>

                        <div className="flex justify-end">
                            <Button type="submit" disabled={processing}>
                                {processing && <Spinner />}
                                {t('common.save')}{' '}
                            </Button>
                        </div>
                    </form>
                </TabsContent>

                <TabsContent value="role" className="min-w-0">
                    <Card>
                        <CardContent>
                            <div className="space-y-6">
                                <Heading
                                    variant="small"
                                    title={t(
                                        'orgSettings.monitoring.tabs.role',
                                    )}
                                    description={t(
                                        'orgSettings.monitoring.roleDescription',
                                    )}
                                />

                                <ul className="space-y-3">
                                    {roles.map((role) => {
                                        const isOverriding = Object.values(
                                            role.overrides,
                                        ).some((value) => value !== null);

                                        return (
                                            <li
                                                key={role.id}
                                                className="flex flex-wrap items-center justify-between gap-3 rounded-md border p-4"
                                            >
                                                <div className="min-w-0 space-y-1">
                                                    <div className="flex flex-wrap items-center gap-2">
                                                        <span className="font-medium wrap-anywhere">
                                                            {role.name}
                                                        </span>
                                                        {isOverriding && (
                                                            <Badge variant="neutral">
                                                                {t(
                                                                    'orgSettings.monitoring.overridden',
                                                                )}{' '}
                                                            </Badge>
                                                        )}
                                                    </div>
                                                    {isOverriding ? (
                                                        <p className="text-sm text-muted-foreground">
                                                            {describeMonitoring(
                                                                role.effective,
                                                            )}
                                                        </p>
                                                    ) : (
                                                        <p className="text-sm text-muted-foreground">
                                                            {t(
                                                                'orgSettings.monitoring.usesDefaults',
                                                            )}
                                                        </p>
                                                    )}
                                                </div>

                                                <div className="flex items-center gap-1">
                                                    <RoleMonitoringSheet
                                                        organizationSlug={
                                                            currentOrganization.slug
                                                        }
                                                        organizationSettings={
                                                            settings
                                                        }
                                                        role={role}
                                                        screenshotIntervalOptions={
                                                            screenshotIntervalOptions
                                                        }
                                                        idleReminderOptions={
                                                            idleReminderOptions
                                                        }
                                                    />

                                                    <ClearMonitoringOverridesSheet
                                                        title={t(
                                                            'orgSettings.monitoring.clearOverridesTitle',
                                                            { name: role.name },
                                                        )}
                                                        destroyUrl={destroyRoleMonitoring.url(
                                                            {
                                                                organization:
                                                                    currentOrganization.slug,
                                                                role: role.id,
                                                            },
                                                        )}
                                                        effective={
                                                            role.effective
                                                        }
                                                        inherited={
                                                            role.inherited
                                                        }
                                                        overrides={
                                                            role.overrides
                                                        }
                                                        screenshotIntervalOptions={
                                                            screenshotIntervalOptions
                                                        }
                                                        idleReminderOptions={
                                                            idleReminderOptions
                                                        }
                                                    />
                                                </div>
                                            </li>
                                        );
                                    })}
                                </ul>
                            </div>
                        </CardContent>
                    </Card>
                </TabsContent>

                <TabsContent value="person" className="min-w-0">
                    <Card>
                        <CardContent>
                            <div className="space-y-6">
                                <div className="flex flex-wrap items-start justify-between gap-4">
                                    <Heading
                                        variant="small"
                                        title={t(
                                            'orgSettings.monitoring.tabs.person',
                                        )}
                                        description={t(
                                            'orgSettings.monitoring.personDescription',
                                        )}
                                    />

                                    <Input
                                        value={memberSearch}
                                        onChange={(event) =>
                                            setMemberSearch(event.target.value)
                                        }
                                        placeholder={t(
                                            'orgSettings.monitoring.searchPlaceholder',
                                        )}
                                        aria-label={t(
                                            'orgSettings.monitoring.searchLabel',
                                        )}
                                        className="max-w-xs"
                                    />
                                </div>

                                {members.data.length === 0 ? (
                                    <p className="text-sm text-muted-foreground">
                                        {t(
                                            'orgSettings.monitoring.noMembersMatch',
                                        )}
                                    </p>
                                ) : (
                                    <ul className="space-y-3">
                                        {members.data.map((member) => {
                                            const isOverriding = Object.values(
                                                member.overrides,
                                            ).some((value) => value !== null);

                                            return (
                                                <li
                                                    key={member.id}
                                                    className="flex flex-wrap items-center justify-between gap-3 rounded-md border p-4"
                                                >
                                                    <div className="flex min-w-0 items-center gap-3">
                                                        <UserAvatar
                                                            user={member}
                                                        />
                                                        <div className="min-w-0 space-y-1">
                                                            <div className="flex flex-wrap items-center gap-2">
                                                                <span className="font-medium wrap-anywhere">
                                                                    {
                                                                        member.name
                                                                    }
                                                                </span>
                                                                {member.roleName && (
                                                                    <Badge>
                                                                        {
                                                                            member.roleName
                                                                        }
                                                                    </Badge>
                                                                )}
                                                                {isOverriding && (
                                                                    <Badge variant="neutral">
                                                                        {t(
                                                                            'orgSettings.monitoring.overridden',
                                                                        )}{' '}
                                                                    </Badge>
                                                                )}
                                                            </div>
                                                            {isOverriding ? (
                                                                <p className="text-sm text-muted-foreground">
                                                                    {describeMonitoring(
                                                                        member.effective,
                                                                    )}
                                                                </p>
                                                            ) : (
                                                                <p className="text-sm text-muted-foreground">
                                                                    {t(
                                                                        'orgSettings.monitoring.usesDefaults',
                                                                    )}
                                                                </p>
                                                            )}
                                                        </div>
                                                    </div>

                                                    <div className="flex items-center gap-1">
                                                        <MemberMonitoringSheet
                                                            organizationSlug={
                                                                currentOrganization.slug
                                                            }
                                                            member={member}
                                                            screenshotIntervalOptions={
                                                                screenshotIntervalOptions
                                                            }
                                                            idleReminderOptions={
                                                                idleReminderOptions
                                                            }
                                                        />

                                                        <ClearMonitoringOverridesSheet
                                                            title={t(
                                                                'orgSettings.monitoring.clearOverridesTitle',
                                                                {
                                                                    name: member.name,
                                                                },
                                                            )}
                                                            destroyUrl={destroyMemberMonitoring.url(
                                                                {
                                                                    organization:
                                                                        currentOrganization.slug,
                                                                    user: member.id,
                                                                },
                                                            )}
                                                            effective={
                                                                member.effective
                                                            }
                                                            inherited={
                                                                member.inherited
                                                            }
                                                            overrides={
                                                                member.overrides
                                                            }
                                                            screenshotIntervalOptions={
                                                                screenshotIntervalOptions
                                                            }
                                                            idleReminderOptions={
                                                                idleReminderOptions
                                                            }
                                                        />
                                                    </div>
                                                </li>
                                            );
                                        })}
                                    </ul>
                                )}
                            </div>
                        </CardContent>
                    </Card>

                    {members.data.length > 0 && (
                        <PaginationFooter
                            paginator={members}
                            only={['members', 'membersFilters']}
                            preserveUrl
                        />
                    )}
                </TabsContent>
            </Tabs>
        </>
    );
}
