import { Link, useHttp } from '@inertiajs/react';
import { useEffect, useState } from 'react';
import {
    Sheet,
    SheetBody,
    SheetContent,
    SheetDescription,
    SheetHeader,
    SheetTitle,
} from '@/components/ui/sheet';
import { Spinner } from '@/components/ui/spinner';
import UserAvatar from '@/components/user-avatar';
import type {
    DashboardItemUser,
    DashboardItemUsersResponse,
} from '@/types/company-dashboard';

type Props = {
    readonly fetchUrl: string;
    readonly title: string;
    readonly subtitle: string;
    /** Builds the deep-link for a user. Omit to render the rows without a link (e.g. Needs Attention until the Security page ships). */
    readonly linkFor?: (userId: number) => string;
    readonly onClose: () => void;
};

function UserRow({
    user,
    linkFor,
}: Readonly<{
    user: DashboardItemUser;
    linkFor?: (userId: number) => string;
}>) {
    const content = (
        <>
            <UserAvatar
                user={{ name: user.name, avatar: user.avatarUrl }}
                size="sm"
            />
            <span className="flex-1 truncate text-sm font-medium text-foreground">
                {user.name}
            </span>
            <span className="text-[13px]/[18px] font-medium text-muted-foreground tabular-nums">
                {user.value}
            </span>
        </>
    );

    if (linkFor === undefined) {
        return (
            <div className="flex items-center gap-3 rounded-lg p-2">
                {content}
            </div>
        );
    }

    return (
        <Link
            href={linkFor(user.id)}
            className="flex items-center gap-3 rounded-lg p-2 transition hover:bg-muted"
        >
            {content}
        </Link>
    );
}

export default function ItemUsersSheet({
    fetchUrl,
    title,
    subtitle,
    linkFor,
    onClose,
}: Props) {
    const [response, setResponse] = useState<DashboardItemUsersResponse | null>(
        null,
    );
    const [loading, setLoading] = useState(true);
    const [failed, setFailed] = useState(false);
    const http = useHttp<undefined, DashboardItemUsersResponse>();

    useEffect(() => {
        const request = http;

        request.get(fetchUrl, {
            onSuccess: (data) => setResponse(data),
            onError: () => setFailed(true),
            onFinish: () => setLoading(false),
        });

        return () => request.cancel();
        // The sheet is mounted per item, so this runs once on open.
        // eslint-disable-next-line react-hooks/exhaustive-deps
    }, []);

    const users = response?.users ?? [];

    return (
        <Sheet open onOpenChange={(open) => (open ? undefined : onClose())}>
            <SheetContent className="flex w-full flex-col gap-0 p-0 sm:max-w-96">
                <SheetHeader className="p-6">
                    <SheetTitle>{title}</SheetTitle>
                    <SheetDescription>{subtitle}</SheetDescription>
                </SheetHeader>

                <SheetBody className="gap-1">
                    {loading ? (
                        <div className="flex items-center gap-2 text-sm font-medium text-muted-foreground">
                            <Spinner />
                            Loading…
                        </div>
                    ) : failed ? (
                        <p className="text-sm font-medium text-muted-foreground">
                            We couldn't load this list. Please try again.
                        </p>
                    ) : users.length === 0 ? (
                        <p className="text-sm font-medium text-muted-foreground">
                            No one matches this in the selected period.
                        </p>
                    ) : (
                        users.map((user) => (
                            <UserRow
                                key={user.id}
                                user={user}
                                linkFor={linkFor}
                            />
                        ))
                    )}
                </SheetBody>
            </SheetContent>
        </Sheet>
    );
}
