import { Link, router, usePage } from '@inertiajs/react';
import { LogOutIcon, MenuIcon, SettingsIcon } from 'lucide-react';
import { useTranslation } from 'react-i18next';

import {
    DropdownMenu,
    DropdownMenuContent,
    DropdownMenuItem,
    DropdownMenuLabel,
    DropdownMenuSeparator,
    DropdownMenuTrigger,
} from '@/components/ui/dropdown-menu';
import { useSidebar } from '@/components/ui/sidebar';
import UserAvatar from '@/components/user-avatar';
import { logout } from '@/routes';
import { edit } from '@/routes/profile';

export function Navbar() {
    const { auth } = usePage().props;
    const { toggleSidebar } = useSidebar();
    const { t } = useTranslation();

    function handleLogout() {
        router.post(logout.url());
    }

    return (
        <header className="flex h-14 shrink-0 items-center justify-between border-b bg-background px-4 md:hidden">
            <button
                type="button"
                onClick={toggleSidebar}
                className="flex size-9 items-center justify-center rounded-md text-slate-500 hover:bg-slate-100 dark:text-slate-400 dark:hover:bg-slate-800"
            >
                <MenuIcon strokeWidth={1.5} className="size-5" />
                <span className="sr-only">{t('nav.openMenu')}</span>
            </button>

            <DropdownMenu>
                <DropdownMenuTrigger asChild>
                    <button
                        type="button"
                        className="rounded-sm outline-none focus-visible:ring-2 focus-visible:ring-ring"
                    >
                        <UserAvatar user={auth.user} />
                        <span className="sr-only">
                            {t('nav.openAccountMenu')}
                        </span>
                    </button>
                </DropdownMenuTrigger>
                <DropdownMenuContent
                    align="end"
                    sideOffset={8}
                    className="min-w-56 rounded-lg"
                >
                    <DropdownMenuLabel className="p-0 font-normal">
                        <div className="flex items-center gap-2 px-1 py-1.5 text-left text-sm">
                            <UserAvatar user={auth.user} />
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
                            {t('nav.accountSettings')}
                        </Link>
                    </DropdownMenuItem>
                    <DropdownMenuSeparator />
                    <DropdownMenuItem onClick={handleLogout}>
                        <LogOutIcon />
                        {t('nav.logOut')}
                    </DropdownMenuItem>
                </DropdownMenuContent>
            </DropdownMenu>
        </header>
    );
}
