'use client';

import { Link, usePage } from '@inertiajs/react';
import { Check, ChevronsUpDown, Plus } from 'lucide-react';
import { useState } from 'react';
import { useTranslation } from 'react-i18next';

import CreateOrganizationDialog from '@/components/create-organization-dialog';
import {
    DropdownMenu,
    DropdownMenuContent,
    DropdownMenuItem,
    DropdownMenuLabel,
    DropdownMenuSeparator,
    DropdownMenuShortcut,
    DropdownMenuTrigger,
} from '@/components/ui/dropdown-menu';
import {
    SidebarMenu,
    SidebarMenuButton,
    SidebarMenuItem,
    useSidebar,
} from '@/components/ui/sidebar';
import { cn } from '@/lib/utils';
import dashboard from '@/routes/dashboard';
import type { Organization } from '@/types';

function initialsOf(name: string): string {
    return name
        .split(/\s+/)
        .map((word) => word[0])
        .join('')
        .slice(0, 2)
        .toUpperCase();
}

export function OrganizationSwitcher({
    organizations,
    currentOrganizationId,
}: Readonly<{
    organizations: Organization[];
    currentOrganizationId: number | null;
}>) {
    const { isMobile } = useSidebar();
    const { can } = usePage().props;
    const { t } = useTranslation();
    const [createOpen, setCreateOpen] = useState(false);
    const activeOrganization = organizations.find(
        (organization) => organization.id === currentOrganizationId,
    );

    if (!activeOrganization) {
        return null;
    }

    return (
        <SidebarMenu>
            <SidebarMenuItem>
                <DropdownMenu>
                    <DropdownMenuTrigger asChild>
                        <SidebarMenuButton
                            size="lg"
                            variant="card"
                            aria-label={t(
                                'Switch organization, current {{name}}',
                                {
                                    name: activeOrganization.name,
                                },
                            )}
                            className="h-11 gap-2.5 border-transparent bg-sidebar-selected py-0 pr-2.5 pl-[5px] text-sidebar-accent-foreground group-data-[collapsible=icon]:h-11! group-data-[collapsible=icon]:justify-start group-data-[collapsible=icon]:pl-[5px]! hover:bg-white/20 data-[state=open]:bg-white/20"
                        >
                            <span className="flex size-7.5 shrink-0 items-center justify-center rounded-[10px] bg-sidebar-primary text-xs font-bold text-sidebar-primary-foreground">
                                {initialsOf(activeOrganization.name)}
                            </span>
                            <span className="flex-1 truncate text-sm font-semibold group-data-[collapsible=icon]:hidden">
                                {activeOrganization.name}
                            </span>
                            <ChevronsUpDown className="ml-auto text-sidebar-faint group-data-[collapsible=icon]:hidden" />
                        </SidebarMenuButton>
                    </DropdownMenuTrigger>
                    <DropdownMenuContent
                        className="w-(--radix-dropdown-menu-trigger-width) min-w-56 rounded-lg"
                        align="start"
                        side={isMobile ? 'bottom' : 'right'}
                        sideOffset={4}
                    >
                        <DropdownMenuLabel className="text-xs text-muted-foreground">
                            {t('Organizations')}
                        </DropdownMenuLabel>
                        <div className="space-y-0.5">
                            {organizations.map((organization) => {
                                const isActive =
                                    organization.id === currentOrganizationId;

                                const itemContent = (
                                    <>
                                        <span className="flex-1 truncate">
                                            {organization.name}
                                        </span>

                                        <DropdownMenuShortcut className="max-w-32 truncate text-[11px] capitalize">
                                            {organization.role}
                                        </DropdownMenuShortcut>
                                        {isActive && (
                                            <Check className="size-4" />
                                        )}
                                    </>
                                );

                                if (isActive) {
                                    return (
                                        <DropdownMenuItem
                                            key={organization.id}
                                            onSelect={(event) =>
                                                event.preventDefault()
                                            }
                                            className={cn(
                                                'gap-2 p-2',
                                                'bg-accent text-accent-foreground',
                                            )}
                                        >
                                            {itemContent}
                                        </DropdownMenuItem>
                                    );
                                }

                                return (
                                    <DropdownMenuItem
                                        key={organization.id}
                                        asChild
                                        className="gap-2 p-2"
                                    >
                                        <Link
                                            href={
                                                dashboard.index({
                                                    organization:
                                                        organization.slug,
                                                }).url
                                            }
                                            className="flex w-full items-center gap-2"
                                        >
                                            {itemContent}
                                        </Link>
                                    </DropdownMenuItem>
                                );
                            })}
                        </div>
                        {can.createOrganization && (
                            <>
                                <DropdownMenuSeparator />
                                <DropdownMenuItem
                                    className="gap-2 p-2"
                                    onSelect={(event) => event.preventDefault()}
                                    onClick={() => setCreateOpen(true)}
                                >
                                    <div className="flex size-6 items-center justify-center rounded-md border bg-transparent">
                                        <Plus className="size-4" />
                                    </div>
                                    <div className="font-medium text-muted-foreground">
                                        {t('Add organization')}
                                    </div>
                                </DropdownMenuItem>
                            </>
                        )}
                    </DropdownMenuContent>
                </DropdownMenu>
            </SidebarMenuItem>

            {can.createOrganization && (
                <CreateOrganizationDialog
                    open={createOpen}
                    onOpenChange={setCreateOpen}
                />
            )}
        </SidebarMenu>
    );
}
