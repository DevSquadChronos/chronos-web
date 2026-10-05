import { InfiniteScroll, router } from '@inertiajs/react';
import { File, Folder } from 'lucide-react';
import { Badge } from '@/components/ui/badge';
import { Input } from '@/components/ui/input';
import {
    Sheet,
    SheetContent,
    SheetDescription,
    SheetHeader,
    SheetTitle,
} from '@/components/ui/sheet';
import { Spinner } from '@/components/ui/spinner';
import { useDebouncedValue } from '@/hooks/use-debounced-value';
import {
    formatBytes,
    formatOccurredAt,
    joinVolumePath,
} from '@/lib/usb-devices';
import type { UsbDeviceEvent, UsbVolumeFile } from '@/types/members';
import type { Paginator } from '@/types/pagination';

type Props = {
    readonly event: UsbDeviceEvent | null;
    readonly files: Paginator<UsbVolumeFile> | null;
    readonly filesSearch: string | null;
    readonly onClose: () => void;
};

export default function UsbVolumeFilesSheet({
    event,
    files,
    filesSearch,
    onClose,
}: Props) {
    const [search, setSearch] = useDebouncedValue(
        filesSearch ?? '',
        (value) => {
            router.reload({
                data: { filesSearch: value || null, filesPage: null },
                only: ['usbVolumeFiles', 'filesSearch'],
                reset: ['usbVolumeFiles'],
            });
        },
    );

    function handleOpenChange(nextOpen: boolean) {
        if (!nextOpen) {
            setSearch('');
            onClose();
        }
    }

    return (
        <Sheet
            open={event !== null && files !== null}
            onOpenChange={handleOpenChange}
        >
            <SheetContent className="flex w-full flex-col gap-0 p-0 sm:max-w-lg">
                {event && (
                    <SheetHeader className="p-6">
                        <SheetTitle>{event.label}</SheetTitle>
                        <SheetDescription>
                            Files on the device when it was connected on{' '}
                            {formatOccurredAt(event.occurredAt)}.
                        </SheetDescription>
                        <div className="flex flex-wrap items-center gap-2 pt-1 text-sm text-muted-foreground">
                            <span>
                                {event.filesReceived.toLocaleString()} of{' '}
                                {(
                                    event.fileSnapshotTotal ?? 0
                                ).toLocaleString()}{' '}
                                items received
                            </span>
                            {event.fileSnapshotTruncated && (
                                <Badge variant="amber">
                                    Truncated at 10,000 items
                                </Badge>
                            )}
                        </div>
                    </SheetHeader>
                )}

                <div className="flex min-h-0 flex-1 flex-col gap-4 px-6 pb-6">
                    <Input
                        placeholder="Search by file or folder name"
                        value={search}
                        onChange={(changeEvent) =>
                            setSearch(changeEvent.target.value)
                        }
                    />

                    <div className="min-h-0 flex-1 overflow-y-auto">
                        {!files || files.data.length === 0 ? (
                            <p className="py-4 text-center text-sm text-muted-foreground">
                                {search
                                    ? 'No files match this search.'
                                    : 'No files were received for this device.'}
                            </p>
                        ) : (
                            <InfiniteScroll
                                data="usbVolumeFiles"
                                as="ul"
                                onlyNext
                                preserveUrl
                                buffer={200}
                                className="space-y-0.5"
                                loading={
                                    <div className="flex justify-center py-4">
                                        <Spinner />
                                    </div>
                                }
                            >
                                {files.data.map((file) => (
                                    <li
                                        key={file.id}
                                        className="flex items-center gap-3 rounded-lg px-2 py-1.5 hover:bg-muted/60"
                                    >
                                        {file.isDirectory ? (
                                            <Folder className="size-4 shrink-0 text-muted-foreground" />
                                        ) : (
                                            <File className="size-4 shrink-0 text-muted-foreground" />
                                        )}
                                        <span className="min-w-0 flex-1 truncate text-sm">
                                            {joinVolumePath(
                                                file.parentPath,
                                                file.name,
                                            )}
                                        </span>
                                        {file.sizeBytes !== null && (
                                            <span className="shrink-0 text-xs text-muted-foreground">
                                                {formatBytes(file.sizeBytes)}
                                            </span>
                                        )}
                                    </li>
                                ))}
                            </InfiniteScroll>
                        )}
                    </div>
                </div>
            </SheetContent>
        </Sheet>
    );
}
