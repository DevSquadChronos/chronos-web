import { Link, router, usePage } from '@inertiajs/react';
import { ChevronsUpDownIcon, LogOutIcon, SettingsIcon } from 'lucide-react';

import { Badge } from '@/components/ui/badge';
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
import { cn } from '@/lib/utils';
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

    return (
        <SidebarMenu>
            <SidebarMenuItem>
                <DropdownMenu>
                    <DropdownMenuTrigger asChild>
                        <SidebarMenuButton
                            size="lg"
                            className={cn(
                                'group h-auto min-h-12 items-start border border-slate-200 py-2 text-slate-600 dark:border-slate-700 dark:text-slate-300',
                                'hover:border-transparent! hover:bg-slate-100! hover:text-slate-900! dark:hover:bg-slate-700! dark:hover:text-slate-50!',
                                'data-[state=open]:border-transparent! data-[state=open]:bg-indigo-400/5! data-[state=open]:text-indigo-500! dark:data-[state=open]:text-indigo-400!',
                                'group-data-[collapsible=icon]:min-h-8 group-data-[collapsible=icon]:items-center group-data-[collapsible=icon]:border-transparent! group-data-[collapsible=icon]:p-0!',
                            )}
                        >
                            <UserAvatar
                                user={auth.user}
                                square
                                className="rounded-sm group-data-[collapsible=icon]:size-10"
                                fallbackClassName="rounded-sm"
                            />
                            <div className="grid flex-1 gap-0.5 text-left text-sm leading-tight group-data-[collapsible=icon]:hidden">
                                <span className="truncate font-medium">
                                    {auth.user.name}
                                </span>
                                <span className="truncate text-xs tracking-[0.3px] text-slate-500 dark:text-slate-400">
                                    {auth.user.email}
                                </span>
                                {role && (
                                    <Badge
                                        variant="outline"
                                        className="w-fit border-indigo-500/85 bg-indigo-50 tracking-[0.3px] text-indigo-700 capitalize dark:border-indigo-400/85 dark:bg-indigo-950 dark:text-indigo-300"
                                    >
                                        {role}
                                    </Badge>
                                )}
                            </div>
                            <ChevronsUpDownIcon className="ml-auto size-4 self-center group-data-[collapsible=icon]:hidden" />
                        </SidebarMenuButton>
                    </DropdownMenuTrigger>
                    {role && (
                        <Badge
                            variant="outline"
                            className="mt-2 hidden w-full justify-center border-indigo-500/85 bg-indigo-50 tracking-[0.3px] text-indigo-700 capitalize group-data-[collapsible=icon]:flex dark:border-indigo-400/85 dark:bg-indigo-950 dark:text-indigo-300"
                        >
                            {role}
                        </Badge>
                    )}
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
