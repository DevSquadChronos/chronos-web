import { ChevronLeft, ChevronRight, ImageOffIcon } from 'lucide-react';
import { useEffect, useRef } from 'react';
import type { KeyboardEvent, ReactNode } from 'react';
import { Button } from '@/components/ui/button';
import {
    Dialog,
    DialogClose,
    DialogContent,
    DialogDescription,
    DialogTitle,
} from '@/components/ui/dialog';
import { dateTimeFormat } from '@/lib/date-time-format';
import type { CaptureGroup } from '@/types/screencasts';

function formatInZone(
    capturedAt: string,
    timezone: string,
    options: Intl.DateTimeFormatOptions,
    locale = 'en-GB',
): string {
    return dateTimeFormat(locale, {
        ...options,
        timeZone: timezone,
    }).format(new Date(capturedAt));
}

/** Warms the browser cache with the previous and next screencasts so arrowing through them is instant. */
function preloadNeighbours(groups: CaptureGroup[], index: number): void {
    for (const neighbour of [groups[index - 1], groups[index + 1]]) {
        for (const capture of neighbour?.captures ?? []) {
            if (capture.imageUrl !== null) {
                new Image().src = capture.imageUrl;
            }
        }
    }
}

type Props = Readonly<{
    groups: CaptureGroup[];
    openIndex: number | null;
    timezone: string;
    onIndexChange: (index: number | null) => void;
    actions?: ReactNode;
    activity?: (group: CaptureGroup) => ReactNode;
}>;

export default function ScreencastViewer({
    groups,
    openIndex,
    timezone,
    onIndexChange,
    actions,
    activity,
}: Props) {
    const openerRef = useRef<HTMLElement | null>(null);
    const group = openIndex === null ? undefined : groups[openIndex];
    const lastIndex = groups.length - 1;

    useEffect(() => {
        if (openIndex !== null) {
            preloadNeighbours(groups, openIndex);
        }
    }, [groups, openIndex]);

    const goTo = (index: number) => {
        onIndexChange(Math.min(Math.max(index, 0), lastIndex));
    };

    const handleKeyDown = (event: KeyboardEvent<HTMLDivElement>) => {
        if (
            openIndex === null ||
            !event.currentTarget.contains(event.target as Node)
        ) {
            return;
        }

        if (event.key === 'ArrowLeft') {
            event.preventDefault();
            goTo(openIndex - 1);
        }

        if (event.key === 'ArrowRight') {
            event.preventDefault();
            goTo(openIndex + 1);
        }
    };

    if (group === undefined || openIndex === null) {
        return null;
    }

    const time = formatInZone(
        group.capturedAt,
        timezone,
        { hour: 'numeric', minute: '2-digit', hour12: true },
        'en-US',
    );
    const hour = formatInZone(
        group.capturedAt,
        timezone,
        { hour: 'numeric', hour12: true },
        'en-US',
    ).toUpperCase();
    const date = formatInZone(group.capturedAt, timezone, {
        day: 'numeric',
        month: 'short',
        year: 'numeric',
    });

    return (
        <Dialog
            open
            onOpenChange={(open) => {
                if (!open) {
                    onIndexChange(null);
                }
            }}
        >
            <DialogContent
                showCloseButton={false}
                onKeyDown={handleKeyDown}
                onOpenAutoFocus={() => {
                    openerRef.current =
                        document.activeElement instanceof HTMLElement
                            ? document.activeElement
                            : null;
                }}
                onCloseAutoFocus={(event) => {
                    if (openerRef.current?.isConnected) {
                        event.preventDefault();
                        openerRef.current.focus();
                    }
                }}
                className="max-h-[94vh] grid-rows-[auto_minmax(0,1fr)_auto] sm:max-w-6xl"
            >
                <div className="flex flex-wrap items-center gap-4">
                    <div className="flex min-w-0 flex-1 flex-col gap-0.5">
                        <DialogTitle className="text-xl font-semibold tabular-nums">
                            {time}
                        </DialogTitle>
                        <DialogDescription>
                            {hour} · {date} · {openIndex + 1} of {groups.length}
                        </DialogDescription>
                    </div>

                    <div className="flex items-center gap-2">
                        <Button
                            variant="outline-neutral"
                            size="icon-sm"
                            aria-label="Previous screencast"
                            disabled={openIndex === 0}
                            onClick={() => goTo(openIndex - 1)}
                        >
                            <ChevronLeft />
                        </Button>
                        <Button
                            variant="outline-neutral"
                            size="icon-sm"
                            aria-label="Next screencast"
                            disabled={openIndex === lastIndex}
                            onClick={() => goTo(openIndex + 1)}
                        >
                            <ChevronRight />
                        </Button>
                        {actions}
                        <DialogClose asChild>
                            <Button variant="outline-neutral" size="sm">
                                Close
                            </Button>
                        </DialogClose>
                    </div>
                </div>

                <div className="flex min-h-0 items-center justify-center gap-2 overflow-hidden rounded-xl border border-border bg-muted">
                    {group.captures.map((capture, position) =>
                        capture.imageUrl ? (
                            <img
                                key={capture.id}
                                src={capture.imageUrl}
                                alt={
                                    group.captures.length > 1
                                        ? `Screen ${position + 1} of the screencast from ${time}`
                                        : `Screencast from ${time}`
                                }
                                className="max-h-[68vh] min-w-0 flex-1 object-contain"
                            />
                        ) : (
                            <ImageOffIcon
                                key={capture.id}
                                aria-label="Screencast image unavailable"
                                className="m-12 size-10 text-muted-foreground"
                            />
                        ),
                    )}
                </div>

                {activity?.(group)}
            </DialogContent>
        </Dialog>
    );
}
