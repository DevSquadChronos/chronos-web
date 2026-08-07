import { usePage } from '@inertiajs/react';
import { ChevronsUpDown } from 'lucide-react';
import { useEffect, useRef, useState } from 'react';
import { createPortal } from 'react-dom';
import { UserInfo } from '@/components/user-info';
import { UserMenuContent } from '@/components/user-menu-content';
import type { User } from '@/types';

export function NavUser() {
    const { auth } = usePage().props as unknown as {
        auth: { user: User | null };
    };
    const [open, setOpen] = useState(false);
    const [menuPos, setMenuPos] = useState({ bottom: 0, left: 0, width: 0 });
    const buttonRef = useRef<HTMLButtonElement>(null);
    const menuRef = useRef<HTMLUListElement>(null);

    function handleToggle() {
        if (!open && buttonRef.current) {
            const rect = buttonRef.current.getBoundingClientRect();
            setMenuPos({
                bottom: window.innerHeight - rect.top + 8,
                left: rect.left,
                width: rect.width,
            });
        }

        setOpen((p) => !p);
    }

    useEffect(() => {
        if (!open) {
            return;
        }

        function handleClose(e: MouseEvent) {
            if (
                !buttonRef.current?.contains(e.target as Node) &&
                !menuRef.current?.contains(e.target as Node)
            ) {
                setOpen(false);
            }
        }

        document.addEventListener('mousedown', handleClose);

        return () => document.removeEventListener('mousedown', handleClose);
    }, [open]);

    if (!auth.user) {
        return null;
    }

    return (
        <div className="w-full px-2 py-1">
            <button
                ref={buttonRef}
                onClick={handleToggle}
                className="flex w-full items-center gap-3 rounded-md px-2 py-2 text-sm font-semibold text-gray-400 transition-colors hover:bg-gray-800 hover:text-white"
                data-test="sidebar-menu-button"
            >
                <UserInfo user={auth.user} />
                <ChevronsUpDown className="ml-auto h-4 w-4 shrink-0" />
            </button>

            {open &&
                createPortal(
                    <ul
                        ref={menuRef}
                        className="menu fixed z-[9999] w-56 rounded-box bg-base-100 p-1 shadow-lg"
                        style={{
                            bottom: menuPos.bottom,
                            left: menuPos.left,
                            minWidth: menuPos.width,
                        }}
                    >
                        <li className="menu-title px-3 py-2 text-xs">
                            <div className="flex items-center gap-2">
                                <UserInfo user={auth.user} showEmail />
                            </div>
                        </li>

                        <UserMenuContent onClose={() => setOpen(false)} />
                    </ul>,
                    document.body,
                )}
        </div>
    );
}
