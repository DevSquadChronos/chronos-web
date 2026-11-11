import { Head, useForm, usePage } from '@inertiajs/react';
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
    MemberMonitoringRow,
    MonitoringOption,
    RoleMonitoring,
} from '@/types/monitoring';
import type { Paginator } from '@/types/pagination';

type MonitoringSection = 'organization' | 'role' | 'person';

const SECTIONS: readonly { value: MonitoringSection; label: string }[] = [
    { value: 'organization', label: 'Monitoring' },
    { value: 'role', label: 'Monitoring by role' },
    { value: 'person', label: 'Monitoring by person' },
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

    return (
        <>
            <Head title="Monitoring settings" />

            <h1 className="sr-only">Monitoring settings</h1>

            <Tabs
                value={section}
                onValueChange={setSection}
                orientation="vertical"
                className="flex-col items-stretch gap-6 md:flex-row md:items-start"
            >
                <TabsList
                    aria-label="Monitoring sections"
                    variant="line"
                    className="w-full shrink-0 md:w-48"
                >
                    {SECTIONS.map((entry) => (
                        <TabsTrigger key={entry.value} value={entry.value}>
                            {entry.label}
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
                                        title="Monitoring"
                                    />

                                    <div className="flex items-start justify-between gap-4">
                                        <div className="space-y-0.5">
                                            <Label htmlFor="screenshot_capture">
                                                Screenshot capture
                                            </Label>
                                            <p className="text-sm text-muted-foreground">
                                                Periodic screen captures while a
                                                timer is running.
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
                                            Blur screenshots and the screenshot
                                            interval do not apply while
                                            screenshot capture is off. Their
                                            values are kept and will be used
                                            again when you turn capture back on.
                                        </p>
                                    )}

                                    <div className="flex items-start justify-between gap-4">
                                        <div className="space-y-0.5">
                                            <Label htmlFor="blur_screenshots">
                                                Blur screenshots
                                            </Label>
                                            <p className="text-sm text-muted-foreground">
                                                Store a blurred version to
                                                protect sensitive content.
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
                                                Screenshot interval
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
                                                Idle reminder after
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
                                                USB device monitoring
                                            </Label>
                                            <p className="text-sm text-muted-foreground">
                                                Record when members connect or
                                                remove external storage on their
                                                Mac, including a list of the
                                                files on it.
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
                                                Git remote monitoring
                                            </Label>
                                            <p className="text-sm text-muted-foreground">
                                                Record when members add, change
                                                or remove a git remote on their
                                                Mac.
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
                                                Members can delete their own
                                                screenshots
                                            </Label>
                                            <p className="text-sm text-muted-foreground">
                                                Let members remove screenshots
                                                captured of their own activity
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
                                Save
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
                                    title="Monitoring by role"
                                    description="Anything left unset falls back to the organization defaults above."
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
                                                                Overridden
                                                            </Badge>
                                                        )}
                                                    </div>
                                                    {isOverriding ? (
                                                        <p className="text-sm text-muted-foreground">
                                                            Capture{' '}
                                                            {role.effective
                                                                .screenshotCapture
                                                                ? 'on'
                                                                : 'off'}
                                                            {' · '}
                                                            Blur{' '}
                                                            {role.effective
                                                                .blurScreenshots
                                                                ? 'on'
                                                                : 'off'}
                                                            {' · '}
                                                            Every{' '}
                                                            {
                                                                role.effective
                                                                    .screenshotInterval
                                                            }{' '}
                                                            min
                                                            {' · '}
                                                            Idle after{' '}
                                                            {
                                                                role.effective
                                                                    .idleReminder
                                                            }{' '}
                                                            min
                                                            {' · '}
                                                            USB{' '}
                                                            {role.effective
                                                                .usbMonitoring
                                                                ? 'on'
                                                                : 'off'}
                                                            {' · '}
                                                            Git{' '}
                                                            {role.effective
                                                                .gitRemoteMonitoring
                                                                ? 'on'
                                                                : 'off'}
                                                        </p>
                                                    ) : (
                                                        <p className="text-sm text-muted-foreground">
                                                            Uses organization
                                                            defaults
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
                                                        title={`Clear monitoring overrides for ${role.name}?`}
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
                                        title="Monitoring by person"
                                        description="A person's own rules win over their role's rules."
                                    />

                                    <Input
                                        value={memberSearch}
                                        onChange={(event) =>
                                            setMemberSearch(event.target.value)
                                        }
                                        placeholder="Search by name or email"
                                        aria-label="Search members by name or email"
                                        className="max-w-xs"
                                    />
                                </div>

                                {members.data.length === 0 ? (
                                    <p className="text-sm text-muted-foreground">
                                        No members match this search.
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
                                                                        Overridden
                                                                    </Badge>
                                                                )}
                                                            </div>
                                                            {isOverriding ? (
                                                                <p className="text-sm text-muted-foreground">
                                                                    Capture{' '}
                                                                    {member
                                                                        .effective
                                                                        .screenshotCapture
                                                                        ? 'on'
                                                                        : 'off'}
                                                                    {' · '}
                                                                    Blur{' '}
                                                                    {member
                                                                        .effective
                                                                        .blurScreenshots
                                                                        ? 'on'
                                                                        : 'off'}
                                                                    {' · '}
                                                                    Every{' '}
                                                                    {
                                                                        member
                                                                            .effective
                                                                            .screenshotInterval
                                                                    }{' '}
                                                                    min
                                                                    {' · '}
                                                                    Idle after{' '}
                                                                    {
                                                                        member
                                                                            .effective
                                                                            .idleReminder
                                                                    }{' '}
                                                                    min
                                                                    {' · '}
                                                                    USB{' '}
                                                                    {member
                                                                        .effective
                                                                        .usbMonitoring
                                                                        ? 'on'
                                                                        : 'off'}
                                                                    {' · '}
                                                                    Git{' '}
                                                                    {member
                                                                        .effective
                                                                        .gitRemoteMonitoring
                                                                        ? 'on'
                                                                        : 'off'}
                                                                </p>
                                                            ) : (
                                                                <p className="text-sm text-muted-foreground">
                                                                    Uses
                                                                    organization
                                                                    defaults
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
                                                            title={`Clear monitoring overrides for ${member.name}?`}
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
