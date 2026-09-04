'use client';

import { Link } from '@inertiajs/react';
import { Building2, Check, ChevronsUpDown, Plus } from 'lucide-react';
import { useState } from 'react';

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

export function OrganizationSwitcher({
    organizations,
    currentOrganizationId,
}: {
    organizations: Organization[];
    currentOrganizationId: number | null;
}) {
    const { isMobile } = useSidebar();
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
                            className={cn(
                                'border border-slate-200 text-slate-600 dark:border-slate-700 dark:text-slate-300',
                                'hover:border-transparent! hover:bg-slate-100! hover:text-slate-900! dark:hover:bg-slate-700! dark:hover:text-slate-50!',
                                'data-[state=open]:border-transparent! data-[state=open]:bg-indigo-400/5! data-[state=open]:text-indigo-500! dark:data-[state=open]:text-indigo-400!',
                                'group-data-[collapsible=icon]:border-transparent! group-data-[collapsible=icon]:p-0!',
                            )}
                        >
                            <div className="flex aspect-square size-8 items-center justify-center rounded-sm bg-sidebar-primary text-sidebar-primary-foreground group-data-[collapsible=icon]:size-10">
                                <Building2 className="size-5" />
                            </div>
                            <div className="grid flex-1 text-left text-sm leading-tight">
                                <span className="truncate font-medium">
                                    {activeOrganization.name}
                                </span>
                                <span className="truncate text-xs text-slate-500 dark:text-slate-400">
                                    Organization
                                </span>
                            </div>
                            <ChevronsUpDown className="ml-auto" />
                        </SidebarMenuButton>
                    </DropdownMenuTrigger>
                    <DropdownMenuContent
                        className="w-(--radix-dropdown-menu-trigger-width) min-w-56 rounded-lg"
                        align="start"
                        side={isMobile ? 'bottom' : 'right'}
                        sideOffset={4}
                    >
                        <DropdownMenuLabel className="text-xs text-muted-foreground">
                            Organizations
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
                                Add organization
                            </div>
                        </DropdownMenuItem>
                    </DropdownMenuContent>
                </DropdownMenu>
            </SidebarMenuItem>

            <CreateOrganizationDialog
                open={createOpen}
                onOpenChange={setCreateOpen}
            />
        </SidebarMenu>
    );
}
