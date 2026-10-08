import type { ReactNode } from 'react';
import {
    Dialog,
    DialogContent,
    DialogDescription,
    DialogHeader,
    DialogTitle,
    DialogTrigger,
} from '@/components/ui/dialog';

function formatDateTime(capturedAt: string, timezone: string): string {
    return new Intl.DateTimeFormat('en-US', {
        dateStyle: 'medium',
        timeStyle: 'short',
        timeZone: timezone,
    }).format(new Date(capturedAt));
}

type Props = Readonly<{
    imageUrl: string;
    capturedAt: string;
    timezone: string;
    children: ReactNode;
}>;

export default function CapturePreviewDialog({
    imageUrl,
    capturedAt,
    timezone,
    children,
}: Props) {
    const title = formatDateTime(capturedAt, timezone);

    return (
        <Dialog>
            <DialogTrigger asChild>{children}</DialogTrigger>

            <DialogContent className="max-h-[90vh] overflow-y-auto sm:max-w-5xl">
                <DialogHeader>
                    <DialogTitle>{title}</DialogTitle>
                    <DialogDescription className="sr-only">
                        Full-size capture taken on {title}
                    </DialogDescription>
                </DialogHeader>

                <img
                    src={imageUrl}
                    alt={`Capture taken on ${title}`}
                    className="w-full rounded-md border border-slate-200 dark:border-slate-700"
                />
            </DialogContent>
        </Dialog>
    );
}
