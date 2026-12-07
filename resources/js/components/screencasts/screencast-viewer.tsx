import { ChevronLeft, ChevronRight, ImageOffIcon } from 'lucide-react';
import { useEffect, useRef } from 'react';
import type { KeyboardEvent, ReactNode } from 'react';
import { useTranslation } from 'react-i18next';
import { Button } from '@/components/ui/button';
import {
    Dialog,
    DialogClose,
    DialogContent,
    DialogDescription,
    DialogTitle,
} from '@/components/ui/dialog';
import { dateTimeFormat } from '@/lib/date-time-format';
import { useFormat } from '@/lib/format';
import type { CaptureGroup } from '@/types/screencasts';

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
    const { t } = useTranslation();
    const { locale } = useFormat();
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

    const moment = new Date(group.capturedAt);
    const time = dateTimeFormat(locale, {
        hour: 'numeric',
        minute: '2-digit',
        timeZone: timezone,
    }).format(moment);
    const hour = dateTimeFormat(locale, {
        hour: 'numeric',
        timeZone: timezone,
    }).format(moment);
    const day = dateTimeFormat(locale, {
        day: 'numeric',
        month: 'short',
        year: 'numeric',
        timeZone: timezone,
    }).format(moment);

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
                            {t(
                                '{{hour}} · {{date}} · {{current}} of {{total}}',
                                {
                                    hour,
                                    date: day,
                                    current: openIndex + 1,
                                    total: groups.length,
                                },
                            )}
                        </DialogDescription>
                    </div>

                    <div className="flex items-center gap-2">
                        <Button
                            variant="outline-neutral"
                            size="icon-sm"
                            aria-label={t('Previous screencast')}
                            disabled={openIndex === 0}
                            onClick={() => goTo(openIndex - 1)}
                        >
                            <ChevronLeft />
                        </Button>
                        <Button
                            variant="outline-neutral"
                            size="icon-sm"
                            aria-label={t('Next screencast')}
                            disabled={openIndex === lastIndex}
                            onClick={() => goTo(openIndex + 1)}
                        >
                            <ChevronRight />
                        </Button>
                        {actions}
                        <DialogClose asChild>
                            <Button variant="outline-neutral" size="sm">
                                {t('Close')}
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
                                        ? t(
                                              'Screen {{position}} of the screencast from {{time}}',
                                              {
                                                  position: position + 1,
                                                  time,
                                              },
                                          )
                                        : t('Screencast from {{time}}', {
                                              time,
                                          })
                                }
                                className="max-h-[68vh] min-w-0 flex-1 object-contain"
                            />
                        ) : (
                            <ImageOffIcon
                                key={capture.id}
                                aria-label={t('Screencast image unavailable')}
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
