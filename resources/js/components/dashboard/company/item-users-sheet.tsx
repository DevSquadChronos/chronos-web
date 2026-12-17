import { Link, useHttp } from '@inertiajs/react';
import { useEffect, useState } from 'react';
import { useTranslation } from 'react-i18next';
import { SkeletonBlock } from '@/components/dashboard/section-card';
import {
    Sheet,
    SheetBody,
    SheetContent,
    SheetDescription,
    SheetHeader,
    SheetTitle,
} from '@/components/ui/sheet';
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
    /** Turns the raw row value into display text, e.g. a timestamp into a localized date. */
    readonly formatValue?: (value: string) => string;
    readonly emptyText?: string;
    readonly onClose: () => void;
};

function UserRow({
    user,
    linkFor,
    formatValue,
}: Readonly<{
    user: DashboardItemUser;
    linkFor?: (userId: number) => string;
    formatValue?: (value: string) => string;
}>) {
    const content = (
        <>
            <UserAvatar
                user={{ name: user.name, avatar: user.avatarUrl }}
                size="sm"
            />
            <div className="flex min-w-0 flex-1 flex-col">
                <span className="truncate text-sm font-medium text-foreground">
                    {user.name}
                </span>
                {user.detail !== undefined && (
                    <span className="truncate text-[13px]/[18px] text-muted-foreground">
                        {user.detail}
                    </span>
                )}
            </div>
            <span className="shrink-0 text-[13px]/[18px] font-medium text-muted-foreground tabular-nums">
                {formatValue === undefined
                    ? user.value
                    : formatValue(user.value)}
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

function UserRowSkeleton() {
    return (
        <div className="flex items-center gap-3 p-2">
            <SkeletonBlock className="size-8 shrink-0 rounded-full" />
            <SkeletonBlock className="h-4 flex-1" />
            <SkeletonBlock className="h-3 w-16 shrink-0" />
        </div>
    );
}

export default function ItemUsersSheet({
    fetchUrl,
    title,
    subtitle,
    linkFor,
    formatValue,
    emptyText,
    onClose,
}: Props) {
    const { t } = useTranslation();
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
                        ['first', 'second', 'third', 'fourth'].map((row) => (
                            <UserRowSkeleton key={`item-user-${row}`} />
                        ))
                    ) : failed ? (
                        <p className="text-sm font-medium text-muted-foreground">
                            {t("We couldn't load this list. Please try again.")}
                        </p>
                    ) : users.length === 0 ? (
                        <p className="text-sm font-medium text-muted-foreground">
                            {emptyText ??
                                t(
                                    'No one matches this in the selected period.',
                                )}
                        </p>
                    ) : (
                        users.map((user) => (
                            <UserRow
                                key={user.id}
                                user={user}
                                linkFor={linkFor}
                                formatValue={formatValue}
                            />
                        ))
                    )}
                </SheetBody>
            </SheetContent>
        </Sheet>
    );
}
