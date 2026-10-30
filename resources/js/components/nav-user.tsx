import { Link, router, usePage } from '@inertiajs/react';
import { ChevronsUpDownIcon, LogOutIcon, SettingsIcon } from 'lucide-react';

import {
    DropdownMenu,
    DropdownMenuContent,
    DropdownMenuItem,
    DropdownMenuLabel,
    DropdownMenuSeparator,
    DropdownMenuTrigger,
} from '@/components/ui/dropdown-menu';
import {
    SidebarMenu,
    SidebarMenuButton,
    SidebarMenuItem,
    useSidebar,
} from '@/components/ui/sidebar';
import UserAvatar from '@/components/user-avatar';
import { logout } from '@/routes';
import { edit } from '@/routes/profile';

export function NavUser({ role }: Readonly<{ role?: string }>) {
    const { auth } = usePage().props;
    const { isMobile } = useSidebar();

    function handleLogout() {
        router.post(logout.url());
    }

    if (isMobile) {
        return null;
    }

    if (!auth.user) {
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
                            aria-label="Account menu"
                            className="h-auto items-start gap-2.5 p-1 group-data-[collapsible=icon]:p-1!"
                        >
                            <UserAvatar
                                user={auth.user}
                                className="size-8 shrink-0 rounded-[9px]"
                                fallbackClassName="rounded-[9px] bg-[rgb(212_196_234/0.1)] text-xs font-semibold text-sidebar-primary dark:bg-[rgb(212_196_234/0.1)] dark:text-sidebar-primary"
                            />
                            <span className="flex min-w-0 flex-1 flex-col items-start gap-0.5 group-data-[collapsible=icon]:hidden">
                                <span className="max-w-full truncate text-[13px]/[18px] font-semibold text-sidebar-accent-foreground">
                                    {auth.user.name}
                                </span>
                                <span className="max-w-full truncate text-xs font-medium text-sidebar-faint">
                                    {auth.user.email}
                                </span>
                                {role && (
                                    <span className="mt-1.5 rounded-[6px] border border-[rgb(212_196_234/0.35)] bg-[rgb(212_196_234/0.08)] px-1.5 text-xs font-semibold text-thistle capitalize">
                                        {role}
                                    </span>
                                )}
                            </span>
                            <ChevronsUpDownIcon className="ml-auto size-3.5! self-center text-sidebar-faint group-data-[collapsible=icon]:hidden" />
                        </SidebarMenuButton>
                    </DropdownMenuTrigger>
                    <DropdownMenuContent
                        className="w-(--radix-dropdown-menu-trigger-width) min-w-56 rounded-lg"
                        side={isMobile ? 'bottom' : 'right'}
                        align="end"
                        sideOffset={4}
                    >
                        <DropdownMenuLabel className="p-0 font-normal">
                            <div className="flex items-center gap-2 px-1 py-1.5 text-left text-sm">
                                <UserAvatar
                                    user={auth.user}
                                    square
                                    className="rounded-sm"
                                    fallbackClassName="rounded-sm"
                                />
                                <div className="grid flex-1 text-left text-sm leading-tight">
                                    <span className="truncate font-medium">
                                        {auth.user.name}
                                    </span>
                                    <span className="truncate text-xs text-muted-foreground">
                                        {auth.user.email}
                                    </span>
                                </div>
                            </div>
                        </DropdownMenuLabel>
                        <DropdownMenuSeparator />
                        <DropdownMenuItem asChild>
                            <Link href={edit()}>
                                <SettingsIcon />
                                Account settings
                            </Link>
                        </DropdownMenuItem>
                        <DropdownMenuSeparator />
                        <DropdownMenuItem onClick={handleLogout}>
                            <LogOutIcon />
                            Log out
                        </DropdownMenuItem>
                    </DropdownMenuContent>
                </DropdownMenu>
            </SidebarMenuItem>
        </SidebarMenu>
    );
}
