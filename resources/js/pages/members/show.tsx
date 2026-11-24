import { Head, Link, router, usePage } from '@inertiajs/react';
import { ArrowLeft, Check, Lock, Minus } from 'lucide-react';
import { useState } from 'react';
import { useTranslation } from 'react-i18next';
import Heading from '@/components/heading';
import GitRemotesTab from '@/components/members/git-remotes-tab';
import { localizePermissions } from '@/components/members/permission-copy';
import UsbDevicesTab from '@/components/members/usb-devices-tab';
import UsbVolumeFilesSheet from '@/components/members/usb-volume-files-sheet';
import { PageTitle } from '@/components/page-header';
import { Card, CardContent } from '@/components/ui/card';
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

type Props = {
    readonly member: Member;
    readonly canEdit: boolean;
    readonly lockedReason: LockedReason;
    readonly roles: RoleOption[];
    readonly permissions: Permission[];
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
                    {t('members.show.back')}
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
                                        {t('members.show.deactivated', {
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
                        {t('members.show.tabs.rolesPermissions')}
                    </TabsTrigger>
                    <TabsTrigger value="usb-devices">
                        {t('members.show.tabs.usbDevices')}
                    </TabsTrigger>
                    <TabsTrigger value="git-remotes">
                        {t('members.show.tabs.gitRemotes')}
                    </TabsTrigger>
                </TabsList>

                <TabsContent value="roles-permissions">
                    <Card>
                        <CardContent className="grid gap-6">
                            {!canEdit && lockedReason && (
                                <div className="flex items-center gap-3 rounded-lg bg-muted/60 p-3 text-sm text-muted-foreground">
                                    <Lock className="size-4 shrink-0" />
                                    {lockedReason === 'owner'
                                        ? t('members.show.lockedOwner')
                                        : t('members.show.lockedSelf')}
                                </div>
                            )}

                            <div className="grid gap-2">
                                <Label htmlFor="role">
                                    {t('members.show.assignRole')}
                                </Label>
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
                                    {t('members.show.roleHint', {
                                        name: member.name.split(' ')[0],
                                    })}
                                </p>
                            </div>

                            <Separator />

                            <div>
                                <Heading
                                    variant="small"
                                    title={t('members.show.permissions')}
                                    description={t(
                                        'members.show.permissionsCount',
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
                                                            {t(
                                                                'members.show.granted',
                                                            )}
                                                        </span>
                                                    </>
                                                ) : (
                                                    <>
                                                        <Minus
                                                            className="size-4 text-muted-foreground"
                                                            aria-hidden
                                                        />
                                                        <span className="sr-only">
                                                            {t(
                                                                'members.show.notGranted',
                                                            )}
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
