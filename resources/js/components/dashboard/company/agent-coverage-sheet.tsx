import { useHttp } from '@inertiajs/react';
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
import { useFormat } from '@/lib/format';
import type {
    NotReportingDevice,
    NotReportingDevicesResponse,
} from '@/types/company-dashboard';

type Props = {
    readonly fetchUrl: string;
    readonly onClose: () => void;
};

const LAST_SEEN_FORMAT: Intl.DateTimeFormatOptions = {
    day: 'numeric',
    month: 'short',
    hour: 'numeric',
    minute: '2-digit',
};

function DeviceRow({ device }: Readonly<{ device: NotReportingDevice }>) {
    const { t } = useTranslation();
    const { date } = useFormat();

    return (
        <div className="flex items-center gap-3 rounded-lg p-2">
            <UserAvatar
                user={{ name: device.userName, avatar: device.avatarUrl }}
                size="sm"
            />
            <div className="flex min-w-0 flex-1 flex-col">
                <span className="truncate text-sm font-medium text-foreground">
                    {device.userName}
                </span>
                <span className="truncate text-[13px]/[18px] text-muted-foreground">
                    {device.computerName ?? t('Unknown computer')}
                </span>
            </div>
            <span className="shrink-0 text-[13px]/[18px] font-medium text-muted-foreground tabular-nums">
                {t('Last seen {{date}}', {
                    date: date(device.lastSeenAt, LAST_SEEN_FORMAT),
                })}
            </span>
        </div>
    );
}

function DeviceRowSkeleton() {
    return (
        <div className="flex items-center gap-3 p-2">
            <SkeletonBlock className="size-8 shrink-0 rounded-full" />
            <SkeletonBlock className="h-4 flex-1" />
            <SkeletonBlock className="h-3 w-20 shrink-0" />
        </div>
    );
}

export default function AgentCoverageSheet({ fetchUrl, onClose }: Props) {
    const { t } = useTranslation();
    const [devices, setDevices] = useState<NotReportingDevice[]>([]);
    const [loading, setLoading] = useState(true);
    const [failed, setFailed] = useState(false);
    const http = useHttp<undefined, NotReportingDevicesResponse>();

    useEffect(() => {
        const request = http;

        request.get(fetchUrl, {
            onSuccess: (data) => setDevices(data.devices),
            onError: () => setFailed(true),
            onFinish: () => setLoading(false),
        });

        return () => request.cancel();
        // The sheet is mounted per open, so this runs once.
        // eslint-disable-next-line react-hooks/exhaustive-deps
    }, []);

    return (
        <Sheet open onOpenChange={(open) => (open ? undefined : onClose())}>
            <SheetContent className="flex w-full flex-col gap-0 p-0 sm:max-w-96">
                <SheetHeader className="p-6">
                    <SheetTitle>{t('Not reporting')}</SheetTitle>
                    <SheetDescription>
                        {t('Computers that did not report in this period')}
                    </SheetDescription>
                </SheetHeader>

                <SheetBody className="gap-1">
                    {loading ? (
                        ['first', 'second', 'third', 'fourth'].map((row) => (
                            <DeviceRowSkeleton key={`device-${row}`} />
                        ))
                    ) : failed ? (
                        <p className="text-sm font-medium text-muted-foreground">
                            {t("We couldn't load this list. Please try again.")}
                        </p>
                    ) : devices.length === 0 ? (
                        <p className="text-sm font-medium text-muted-foreground">
                            {t('Every device reported in this period.')}
                        </p>
                    ) : (
                        devices.map((device) => (
                            <DeviceRow key={device.id} device={device} />
                        ))
                    )}
                </SheetBody>
            </SheetContent>
        </Sheet>
    );
}
