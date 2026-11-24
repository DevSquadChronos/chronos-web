import { Deferred } from '@inertiajs/react';
import { FolderOpen, Usb } from 'lucide-react';
import { useTranslation } from 'react-i18next';
import PaginationFooter from '@/components/pagination-footer';
import { Badge } from '@/components/ui/badge';
import { Button } from '@/components/ui/button';
import { Skeleton } from '@/components/ui/skeleton';
import {
    Table,
    TableBody,
    TableCell,
    TableEmpty,
    TableHead,
    TableHeader,
    TableRow,
} from '@/components/ui/table';
import { useFormat } from '@/lib/format';
import { formatBytes, formatOccurredAt, formatUsbId } from '@/lib/usb-devices';
import type { UsbDeviceEvent } from '@/types/members';
import type { Paginator } from '@/types/pagination';

type Props = {
    readonly events: Paginator<UsbDeviceEvent> | undefined;
    readonly onViewFiles: (event: UsbDeviceEvent) => void;
};

function UsbDevicesSkeleton() {
    return (
        <div className="space-y-3 p-5">
            {[0, 1, 2].map((row) => (
                <div key={row} className="flex items-center gap-4">
                    <Skeleton className="size-9 rounded-full" />
                    <div className="flex-1 space-y-2">
                        <Skeleton className="h-4 w-1/3" />
                        <Skeleton className="h-3 w-1/2" />
                    </div>
                    <Skeleton className="h-5 w-20" />
                </div>
            ))}
        </div>
    );
}

function deviceDetails(event: UsbDeviceEvent, locale: string): string {
    return [
        event.capacityBytes === null
            ? null
            : formatBytes(event.capacityBytes, locale),
        event.filesystem,
        event.deviceIdentifier,
        event.vendorId === null || event.productId === null
            ? null
            : formatUsbId(event.vendorId, event.productId),
    ]
        .filter((detail): detail is string => detail !== null)
        .join(' · ');
}

export default function UsbDevicesTab({ events, onViewFiles }: Props) {
    const { t } = useTranslation();
    const { locale } = useFormat();
    const usbActionLabels = {
        connected: t('members.usbActions.connected'),
        removed: t('members.usbActions.removed'),
    };

    return (
        <Deferred data="usbDeviceEvents" fallback={<UsbDevicesSkeleton />}>
            {events && (
                <Table
                    footer={
                        <PaginationFooter
                            paginator={events}
                            only={['usbDeviceEvents']}
                        />
                    }
                >
                    <TableHeader>
                        <TableRow>
                            <TableHead>{t('members.table.device')}</TableHead>
                            <TableHead>{t('members.table.details')}</TableHead>
                            <TableHead>{t('members.table.action')}</TableHead>
                            <TableHead>{t('members.table.when')}</TableHead>
                            <TableHead className="w-32" />
                        </TableRow>
                    </TableHeader>
                    <TableBody>
                        {events.data.length === 0 ? (
                            <TableEmpty colSpan={5}>
                                {t('members.table.emptyUsbDevices')}
                            </TableEmpty>
                        ) : (
                            events.data.map((event) => (
                                <TableRow key={event.id}>
                                    <TableCell>
                                        <div className="flex items-center gap-3">
                                            <div className="flex size-9 shrink-0 items-center justify-center rounded-full bg-muted text-muted-foreground">
                                                <Usb className="size-4" />
                                            </div>
                                            <div>
                                                <p className="text-sm font-medium">
                                                    {event.label}
                                                </p>
                                                {(event.vendor ||
                                                    event.model) && (
                                                    <p className="text-sm text-muted-foreground">
                                                        {[
                                                            event.vendor,
                                                            event.model,
                                                        ]
                                                            .filter(Boolean)
                                                            .join(' ')}
                                                    </p>
                                                )}
                                            </div>
                                        </div>
                                    </TableCell>
                                    <TableCell className="text-sm text-muted-foreground">
                                        {deviceDetails(event, locale)}
                                    </TableCell>
                                    <TableCell>
                                        <Badge
                                            variant={
                                                event.action === 'connected'
                                                    ? 'primary'
                                                    : 'neutral'
                                            }
                                        >
                                            {usbActionLabels[event.action]}
                                        </Badge>
                                    </TableCell>
                                    <TableCell className="text-sm whitespace-nowrap">
                                        {formatOccurredAt(
                                            event.occurredAt,
                                            locale,
                                        )}
                                    </TableCell>
                                    <TableCell className="text-right">
                                        {event.action === 'connected' &&
                                            (event.fileSnapshotTotal ?? 0) >
                                                0 && (
                                                <Button
                                                    type="button"
                                                    variant="outline-neutral"
                                                    size="sm"
                                                    onClick={() =>
                                                        onViewFiles(event)
                                                    }
                                                >
                                                    <FolderOpen />
                                                    {t(
                                                        'members.rowActions.viewFiles',
                                                    )}
                                                </Button>
                                            )}
                                    </TableCell>
                                </TableRow>
                            ))
                        )}
                    </TableBody>
                </Table>
            )}
        </Deferred>
    );
}
