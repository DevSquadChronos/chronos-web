import { useHttp, usePage, router } from '@inertiajs/react';
import { Bell, CheckCheck, Trash2, X } from 'lucide-react';
import { useState } from 'react';
import {
    index as notificationsIndex,
    readAll as notificationsReadAll,
    deleteAll as notificationsDeleteAll,
} from '@/actions/App/Http/Controllers/NotificationsController';
import { Badge } from '@/components/ui/badge';
import { Button } from '@/components/ui/button';
import { NotificationItem } from '@/components/ui/notifications/item';
import type { Notification } from '@/components/ui/notifications/item';
import {
    Sheet,
    SheetContent,
    SheetHeader,
    SheetTitle,
    SheetTrigger,
} from '@/components/ui/sheet';

export function NotificationsBell() {
    const { notificationsCount } = usePage().props as unknown as {
        notificationsCount: number;
    };
    const [notifications, setNotifications] = useState<Notification[]>([]);
    const [open, setOpen] = useState(false);
    const [loading, setLoading] = useState(false);
    const [confirmDelete, setConfirmDelete] = useState(false);
    const [confirmRead, setConfirmRead] = useState(false);

    const { get } = useHttp({});

    function fetchNotifications() {
        setLoading(true);
        get(notificationsIndex().url, {
            onSuccess: (data) => {
                setNotifications(data as Notification[]);
                setLoading(false);
            },
            onError: () => setLoading(false),
        });
    }

    function handleOpen(isOpen: boolean) {
        setOpen(isOpen);
        setConfirmDelete(false);
        setConfirmRead(false);

        if (isOpen) {
            fetchNotifications();
        }
    }

    function markNotificationAsRead(notification: Notification): Notification {
        return { ...notification, read_at: new Date().toISOString() };
    }

    function handleReadAllSuccess() {
        setNotifications((prev) => prev.map(markNotificationAsRead));
        setConfirmRead(false);
    }

    function handleReadAll() {
        router.patch(
            notificationsReadAll().url,
            {},
            { preserveState: true, onSuccess: handleReadAllSuccess },
        );
    }

    function handleDeleteAll() {
        router.delete(notificationsDeleteAll().url, {
            preserveState: true,
            onSuccess: () => {
                setNotifications([]);
                setConfirmDelete(false);
            },
        });
    }

    const hasNotifications = notifications.length > 0;

    return (
        <Sheet open={open} onOpenChange={handleOpen}>
            <SheetTrigger asChild>
                <Button ghost square sm className="relative">
                    <Bell className="size-5" />
                    {notificationsCount > 0 && (
                        <Badge className="absolute -top-1 -right-1 flex size-5 items-center justify-center rounded-full p-0 text-[10px]">
                            {notificationsCount > 9 ? '9+' : notificationsCount}
                        </Badge>
                    )}
                    <span className="sr-only">Notifications</span>
                </Button>
            </SheetTrigger>

            <SheetContent side="right" className="flex flex-col gap-0 p-0">
                <SheetHeader className="border-b border-base-300 p-4">
                    <div className="flex items-center justify-between">
                        <SheetTitle>Notifications</SheetTitle>
                        <div className="flex items-center gap-1">
                            {hasNotifications && (
                                <>
                                    <button
                                        type="button"
                                        onClick={() => {
                                            setConfirmRead(true);
                                            setConfirmDelete(false);
                                        }}
                                        className="cursor-pointer p-1 text-base-content/40 transition-colors hover:text-base-content"
                                        title="Mark all as read"
                                    >
                                        <CheckCheck className="size-5" />
                                    </button>
                                    <button
                                        type="button"
                                        onClick={() => {
                                            setConfirmDelete(true);
                                            setConfirmRead(false);
                                        }}
                                        className="cursor-pointer p-1 text-error/60 transition-colors hover:text-error"
                                        title="Delete all notifications"
                                    >
                                        <Trash2 className="size-5" />
                                    </button>
                                </>
                            )}
                            <button
                                type="button"
                                onClick={() => setOpen(false)}
                                className="cursor-pointer p-1 text-base-content/40 transition-colors hover:text-base-content"
                                aria-label="Close"
                            >
                                <X className="size-5" />
                            </button>
                        </div>
                    </div>
                </SheetHeader>

                {confirmRead && (
                    <div className="flex items-center justify-between gap-2 border-b border-base-300 bg-base-200 px-4 py-3 text-sm">
                        <span>Mark all notifications as read?</span>
                        <div className="flex gap-2">
                            <Button
                                xs
                                ghost
                                onClick={() => setConfirmRead(false)}
                            >
                                Cancel
                            </Button>
                            <Button xs primary onClick={handleReadAll}>
                                Confirm
                            </Button>
                        </div>
                    </div>
                )}

                {confirmDelete && (
                    <div className="flex items-center justify-between gap-2 border-b border-base-300 bg-error/10 px-4 py-3 text-sm">
                        <span>Delete all notifications?</span>
                        <div className="flex gap-2">
                            <Button
                                xs
                                ghost
                                onClick={() => setConfirmDelete(false)}
                            >
                                Cancel
                            </Button>
                            <Button xs error onClick={handleDeleteAll}>
                                Delete
                            </Button>
                        </div>
                    </div>
                )}

                <div className="flex-1 overflow-y-auto">
                    {loading && (
                        <div className="flex items-center justify-center py-12">
                            <div className="size-6 animate-spin rounded-full border-2 border-primary border-t-transparent" />
                        </div>
                    )}

                    {!loading && !hasNotifications && (
                        <div className="flex flex-col items-center justify-center gap-2 py-16 text-base-content/40">
                            <Bell className="size-10 opacity-30" />
                            <p className="text-sm">No notifications</p>
                        </div>
                    )}

                    {!loading && notifications.length > 0 && (
                        <ul>
                            {notifications.map((n) => (
                                <NotificationItem key={n.id} notification={n} />
                            ))}
                        </ul>
                    )}
                </div>
            </SheetContent>
        </Sheet>
    );
}
