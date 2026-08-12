'use client';

import { Building2, Check, ChevronsUpDown, Plus } from 'lucide-react';
import * as React from 'react';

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

export function OrganizationSwitcher({
    organizations,
}: {
    organizations: {
        name: string;
    }[];
}) {
    const { isMobile } = useSidebar();
    const [activeOrganization, setActiveOrganization] = React.useState(
        organizations[0],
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
                            className="data-[state=open]:bg-sidebar-accent data-[state=open]:text-sidebar-accent-foreground"
                        >
                            <div className="flex aspect-square size-8 items-center justify-center rounded-lg bg-sidebar-primary text-sidebar-primary-foreground">
                                <Building2 className="size-4" />
                            </div>
                            <div className="grid flex-1 text-left text-sm leading-tight">
                                <span className="truncate font-medium">
                                    {activeOrganization.name}
                                </span>
                                <span className="truncate text-xs">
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
                                    organization.name ===
                                    activeOrganization.name;

                                return (
                                    <DropdownMenuItem
                                        key={organization.name}
                                        onClick={() =>
                                            setActiveOrganization(organization)
                                        }
                                        className={cn(
                                            'gap-2 p-2',
                                            isActive &&
                                                'bg-accent text-accent-foreground',
                                        )}
                                    >
                                        <div className="flex size-6 items-center justify-center rounded-md border">
                                            <Building2 className="size-3.5 shrink-0" />
                                        </div>
                                        <span className="flex-1 truncate">
                                            {organization.name}
                                        </span>

                                        <DropdownMenuShortcut>
                                            Owner
                                        </DropdownMenuShortcut>
                                        {isActive && (
                                            <Check className="size-4" />
                                        )}
                                    </DropdownMenuItem>
                                );
                            })}
                        </div>
                        <DropdownMenuSeparator />
                        <DropdownMenuItem className="gap-2 p-2">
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
        </SidebarMenu>
    );
}
