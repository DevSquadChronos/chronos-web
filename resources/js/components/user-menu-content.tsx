import { Link, router } from '@inertiajs/react';
import { LogOut, Settings } from 'lucide-react';

import { useMobileNavigation } from '@/hooks/use-mobile-navigation';
import { logout } from '@/routes';
import { edit } from '@/routes/profile';

type Props = {
    readonly onClose?: () => void;
};

export function UserMenuContent({ onClose }: Props) {
    const cleanup = useMobileNavigation();

    const handleLogout = () => {
        cleanup();
        onClose?.();
        router.flushAll();
    };

    return (
        <>
            <li>
                <Link
                    href={edit()}
                    prefetch
                    onClick={() => {
                        cleanup();
                        onClose?.();
                    }}
                >
                    <Settings className="h-4 w-4" />
                    Settings
                </Link>
            </li>

            <li>
                <Link
                    href={logout()}
                    as="button"
                    onClick={handleLogout}
                    data-test="logout-button"
                    className="w-full"
                >
                    <LogOut className="h-4 w-4" />
                    Log out
                </Link>
            </li>
        </>
    );
}
