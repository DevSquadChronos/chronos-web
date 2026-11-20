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
import { users as overworkUsersRoute } from '@/routes/dashboard/company/overwork';
import { index as reports } from '@/routes/reports';
import type {
    OverworkSignalKey,
    OverworkSignalUser,
    OverworkSignalUsersResponse,
} from '@/types/company-dashboard';

type Props = {
    readonly organization: string;
    readonly query: Record<string, string>;
    readonly signal: OverworkSignalKey;
    readonly label: string;
    readonly onClose: () => void;
};

function UserRow({
    organization,
    user,
}: Readonly<{ organization: string; user: OverworkSignalUser }>) {
    return (
        <Link
            href={reports.url(
                { organization },
                {
                    query: {
                        tab: 'activity-baseline',
                        person: [String(user.id)],
                    },
                },
            )}
            className="flex items-center gap-3 rounded-lg p-2 transition hover:bg-muted"
        >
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
        </Link>
    );
}

export default function OverworkUsersSheet({
    organization,
    query,
    signal,
    label,
    onClose,
}: Props) {
    const [response, setResponse] =
        useState<OverworkSignalUsersResponse | null>(null);
    const [loading, setLoading] = useState(true);
    const http = useHttp<undefined, OverworkSignalUsersResponse>();

    useEffect(() => {
        const request = http;

        request.get(
            overworkUsersRoute.url({ organization, signal }, { query }),
            {
                onSuccess: (data) => setResponse(data),
                onFinish: () => setLoading(false),
            },
        );

        return () => request.cancel();
        // The sheet is mounted per signal, so this runs once on open.
        // eslint-disable-next-line react-hooks/exhaustive-deps
    }, []);

    const users = response?.users ?? [];

    return (
        <Sheet open onOpenChange={(open) => (open ? undefined : onClose())}>
            <SheetContent className="flex w-full flex-col gap-0 p-0 sm:max-w-96">
                <SheetHeader className="p-6">
                    <SheetTitle>People to check</SheetTitle>
                    <SheetDescription>{label}</SheetDescription>
                </SheetHeader>

                <SheetBody className="gap-1">
                    {loading ? (
                        <div className="flex items-center gap-2 text-sm font-medium text-muted-foreground">
                            <Spinner />
                            Loading…
                        </div>
                    ) : users.length === 0 ? (
                        <p className="text-sm font-medium text-muted-foreground">
                            No one matches this signal in the selected period.
                        </p>
                    ) : (
                        users.map((user) => (
                            <UserRow
                                key={user.id}
                                organization={organization}
                                user={user}
                            />
                        ))
                    )}
                </SheetBody>
            </SheetContent>
        </Sheet>
    );
}
