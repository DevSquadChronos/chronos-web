import { Head, Link, router, usePage } from '@inertiajs/react';
import { ArrowLeft, Check, Lock, Minus } from 'lucide-react';
import { useState } from 'react';
import { useTranslation } from 'react-i18next';
import { toast } from 'sonner';
import Heading from '@/components/heading';
import InputError from '@/components/input-error';
import GitRemotesTab from '@/components/members/git-remotes-tab';
import { localizePermissions } from '@/components/members/permission-copy';
import UsbDevicesTab from '@/components/members/usb-devices-tab';
import UsbVolumeFilesSheet from '@/components/members/usb-volume-files-sheet';
import { PageTitle } from '@/components/page-header';
import { Card, CardContent } from '@/components/ui/card';
import { Combobox } from '@/components/ui/combobox';
import { Label } from '@/components/ui/label';
import {
    Select,
    SelectContent,
    SelectItem,
    SelectTrigger,
    SelectValue,
} from '@/components/ui/select';
import { Separator } from '@/components/ui/separator';
import { Tabs, TabsContent, TabsList, TabsTrigger } from '@/components/ui/tabs';
import UserAvatar from '@/components/user-avatar';
import { useFormat } from '@/lib/format';
import { getPermissionIcon } from '@/lib/permission-icons';
import { cn } from '@/lib/utils';
import { index as membersIndex, show } from '@/routes/members';
import { update as updateReportsTo } from '@/routes/members/reports-to';
import { update as updateRole } from '@/routes/members/role';
import type { Organization } from '@/types';
import type {
    MemberDetailTab,
    GitRemoteEvent,
    UsbDeviceEvent,
    UsbVolumeFile,
} from '@/types/members';
import type { Paginator } from '@/types/pagination';

type Member = {
    id: number;
    name: string;
    email: string;
    avatar: string | null;
    role: string;
    deactivatedAt: string | null;
};

type RoleOption = {
    value: string;
    label: string;
};

type Permission = {
    key: string;
    label: string;
    description: string;
    granted: boolean;
};

type LockedReason = 'owner' | 'self' | null;

type ReportingLineMember = {
    readonly id: number;
    readonly name: string;
};

type ReportingLine =
    | { readonly enabled: false }
    | {
          readonly enabled: true;
          readonly isProductManager: boolean;
          readonly canEdit: boolean;
          readonly reportsTo: ReportingLineMember | null;
          readonly options: readonly {
              readonly value: number;
              readonly label: string;
          }[];
          readonly directReports: readonly ReportingLineMember[];
      };

type Props = {
    readonly member: Member;
    readonly canEdit: boolean;
    readonly lockedReason: LockedReason;
    readonly roles: RoleOption[];
    readonly permissions: Permission[];
    readonly reportingLine: ReportingLine;
    readonly tab: MemberDetailTab;
    readonly usbDeviceEvents?: Paginator<UsbDeviceEvent>;
    readonly usbVolumeFiles: Paginator<UsbVolumeFile> | null;
    readonly filesSearch: string | null;
    readonly gitRemoteEvents?: Paginator<GitRemoteEvent>;
};

type PageProps = {
    organizations: Organization[];
    currentOrganizationId: number | null;
};

export default function MemberShow({
    member,
    canEdit,
    lockedReason,
    roles,
    permissions,
    reportingLine,
    tab: initialTab,
    usbDeviceEvents,
    usbVolumeFiles,
    filesSearch,
    gitRemoteEvents,
}: Props) {
    const { t } = useTranslation();
    const { date, number } = useFormat();
    const localizedPermissions = localizePermissions(permissions, (key) =>
        t(key),
    );
    const { organizations, currentOrganizationId } = usePage<PageProps>().props;
    const [tab, setTab] = useState<MemberDetailTab>(initialTab);
    const [filesEvent, setFilesEvent] = useState<UsbDeviceEvent | null>(null);
    const [reportsToError, setReportsToError] = useState<string | null>(null);
    const currentOrganization = organizations.find(
        (organization) => organization.id === currentOrganizationId,
    );
    const roleLabel =
        roles.find((role) => role.value === member.role)?.label ?? member.role;
    const grantedCount = permissions.filter(
        (permission) => permission.granted,
    ).length;

    function changeRole(role: string) {
        if (!currentOrganization) {
            return;
        }

        router.patch(
            updateRole.url({
                organization: currentOrganization.slug,
                user: member.id,
            }),
            { role },
            { preserveScroll: true },
        );
    }

    function changeReportsTo(value: string | null) {
        if (!currentOrganization) {
            return;
        }

        router.patch(
            updateReportsTo.url({
                organization: currentOrganization.slug,
                user: member.id,
            }),
            { reports_to: value === null ? null : Number(value) },
            {
                preserveScroll: true,
                onSuccess: () => setReportsToError(null),
                onError: (errors) => {
                    const message =
                        errors.reports_to ??
                        t('Could not update the reporting line.');
                    setReportsToError(message);
                    toast.error(message);
                },
            },
        );
    }

    function changeTab(value: string) {
        const nextTab = value as MemberDetailTab;
        setTab(nextTab);

        if (!currentOrganization) {
            return;
        }

        router.get(
            show.url({
                organization: currentOrganization.slug,
                user: member.id,
            }),
            { tab: nextTab },
            {
                only: ['tab'],
                preserveState: true,
                preserveScroll: true,
                replace: true,
            },
        );
    }

    function openFiles(event: UsbDeviceEvent) {
        setFilesEvent(event);

        router.reload({
            data: { filesEvent: event.id, filesSearch: null, filesPage: null },
            only: ['usbVolumeFiles', 'filesSearch'],
            reset: ['usbVolumeFiles'],
        });
    }

    function closeFiles() {
        setFilesEvent(null);

        router.reload({
            data: { filesEvent: null, filesSearch: null, filesPage: null },
            only: ['usbVolumeFiles', 'filesSearch'],
            reset: ['usbVolumeFiles'],
        });
    }

    return (
        <>
            <Head title={member.name} />

            {currentOrganization && (
                <Link
                    href={membersIndex.url({
                        organization: currentOrganization.slug,
                    })}
                    className="inline-flex items-center gap-1.5 text-sm text-muted-foreground hover:text-foreground"
                >
                    <ArrowLeft className="size-3.5" />
                    {t('Back to members')}
                </Link>
            )}

            <Card>
                <CardContent>
                    <div className="flex items-center gap-4">
                        <UserAvatar
                            user={member}
                            className="size-12"
                            fallbackClassName="text-base"
                        />
                        <div>
                            <div className="flex flex-wrap items-center gap-2">
                                <PageTitle className="text-2xl font-bold tracking-normal">
                                    {member.name}
                                </PageTitle>
                                <span className="rounded-full bg-muted px-2.5 py-0.5 text-xs font-medium text-muted-foreground">
                                    {roleLabel}
                                </span>
                                {member.deactivatedAt && (
                                    <span className="rounded-full bg-muted px-2.5 py-0.5 text-xs font-medium text-muted-foreground">
                                        {t('Deactivated {{date}}', {
                                            date: date(member.deactivatedAt, {
                                                dateStyle: 'medium',
                                            }),
                                        })}
                                    </span>
                                )}
                            </div>
                            <p className="mt-0.5 text-muted-foreground">
                                {member.email}
                            </p>
                        </div>
                    </div>
                </CardContent>
            </Card>

            <Tabs value={tab} onValueChange={changeTab} className="gap-[18px]">
                <TabsList>
                    <TabsTrigger value="roles-permissions">
                        {t('Roles & Permissions')}
                    </TabsTrigger>
                    <TabsTrigger value="usb-devices">
                        {t('USB Devices')}
                    </TabsTrigger>
                    <TabsTrigger value="git-remotes">
                        {t('Git Remotes')}
                    </TabsTrigger>
                </TabsList>

                <TabsContent value="roles-permissions">
                    <Card>
                        <CardContent className="grid gap-6">
                            {!canEdit && lockedReason && (
                                <div className="flex items-center gap-3 rounded-lg bg-muted/60 p-3 text-sm text-muted-foreground">
                                    <Lock className="size-4 shrink-0" />
                                    {lockedReason === 'owner'
                                        ? t(
                                              "An Owner's role and permissions cannot be changed.",
                                          )
                                        : t(
                                              'You cannot change your own role or permissions.',
                                          )}
                                </div>
                            )}

                            <div className="grid gap-2">
                                <Label htmlFor="role">{t('Assign role')}</Label>
                                <Select
                                    value={member.role}
                                    onValueChange={changeRole}
                                    disabled={!canEdit}
                                >
                                    <SelectTrigger
                                        id="role"
                                        className="w-full max-w-sm"
                                    >
                                        <SelectValue />
                                    </SelectTrigger>
                                    <SelectContent>
                                        {roles.map((role) => (
                                            <SelectItem
                                                key={role.value}
                                                value={role.value}
                                            >
                                                {role.label}
                                            </SelectItem>
                                        ))}
                                    </SelectContent>
                                </Select>
                                <p className="text-sm text-muted-foreground">
                                    {t(
                                        'Changes what {{name}} can do across the organization.',
                                        {
                                            name: member.name.split(' ')[0],
                                        },
                                    )}
                                </p>
                            </div>

                            {reportingLine.enabled && (
                                <div className="grid gap-2">
                                    <Label htmlFor="reports-to">
                                        {t('Reports to')}
                                    </Label>
                                    <Combobox
                                        label={t('Reports to')}
                                        allLabel={t('No one')}
                                        value={
                                            reportingLine.reportsTo
                                                ? String(
                                                      reportingLine.reportsTo
                                                          .id,
                                                  )
                                                : null
                                        }
                                        groups={[
                                            {
                                                heading: t('Product Managers'),
                                                options:
                                                    reportingLine.options.map(
                                                        (option) => ({
                                                            value: String(
                                                                option.value,
                                                            ),
                                                            label: option.label,
                                                        }),
                                                    ),
                                            },
                                        ]}
                                        onChange={changeReportsTo}
                                        disabled={!reportingLine.canEdit}
                                        chevronDown
                                        className="w-full max-w-sm"
                                    />
                                    <InputError
                                        message={reportsToError ?? undefined}
                                    />
                                    <p className="text-sm text-muted-foreground">
                                        {t(
                                            'The Product Manager {{name}} reports to.',
                                            {
                                                name: member.name.split(' ')[0],
                                            },
                                        )}
                                    </p>
                                    {reportingLine.directReports.length > 0 && (
                                        <div className="mt-2">
                                            <p className="text-sm font-medium text-foreground">
                                                {t('Direct reports')}
                                            </p>
                                            <ul className="mt-1 space-y-1">
                                                {reportingLine.directReports.map(
                                                    (report) => (
                                                        <li
                                                            key={report.id}
                                                            className="text-sm text-muted-foreground"
                                                        >
                                                            {report.name}
                                                        </li>
                                                    ),
                                                )}
                                            </ul>
                                        </div>
                                    )}
                                </div>
                            )}

                            <Separator />

                            <div>
                                <Heading
                                    variant="small"
                                    title={t('Permissions')}
                                    description={t(
                                        '{{granted}} of {{total}} granted',
                                        {
                                            granted: number(grantedCount),
                                            total: number(permissions.length),
                                        },
                                    )}
                                />
                                <div className="mt-2 space-y-1">
                                    {localizedPermissions.map((permission) => {
                                        const Icon = getPermissionIcon(
                                            permission.key,
                                        );

                                        return (
                                            <div
                                                key={permission.key}
                                                className={cn(
                                                    'flex items-center gap-3 rounded-lg px-3 py-2.5',
                                                    permission.granted &&
                                                        'bg-primary/5 dark:bg-indigo-950',
                                                )}
                                            >
                                                <div
                                                    className={cn(
                                                        'flex size-9 shrink-0 items-center justify-center rounded-full',
                                                        permission.granted
                                                            ? 'bg-primary/10 text-primary dark:bg-indigo-900 dark:text-indigo-300'
                                                            : 'bg-muted text-muted-foreground',
                                                    )}
                                                >
                                                    <Icon className="size-4" />
                                                </div>
                                                <div className="flex-1">
                                                    <p
                                                        className={cn(
                                                            'flex items-center gap-2 text-sm font-medium',
                                                            !permission.granted &&
                                                                'text-muted-foreground',
                                                        )}
                                                    >
                                                        {permission.label}
                                                    </p>
                                                    <p className="text-sm text-muted-foreground">
                                                        {permission.description}
                                                    </p>
                                                </div>
                                                {permission.granted ? (
                                                    <>
                                                        <Check
                                                            className="size-4 text-primary dark:text-indigo-300"
                                                            aria-hidden
                                                        />
                                                        <span className="sr-only">
                                                            {t('Granted')}
                                                        </span>
                                                    </>
                                                ) : (
                                                    <>
                                                        <Minus
                                                            className="size-4 text-muted-foreground"
                                                            aria-hidden
                                                        />
                                                        <span className="sr-only">
                                                            {t('Not granted')}
                                                        </span>
                                                    </>
                                                )}
                                            </div>
                                        );
                                    })}
                                </div>
                            </div>
                        </CardContent>
                    </Card>
                </TabsContent>

                <TabsContent value="usb-devices">
                    <UsbDevicesTab
                        events={usbDeviceEvents}
                        onViewFiles={openFiles}
                    />
                </TabsContent>

                <TabsContent value="git-remotes">
                    <GitRemotesTab events={gitRemoteEvents} />
                </TabsContent>
            </Tabs>

            <UsbVolumeFilesSheet
                event={filesEvent}
                files={usbVolumeFiles}
                filesSearch={filesSearch}
                onClose={closeFiles}
            />
        </>
    );
}
