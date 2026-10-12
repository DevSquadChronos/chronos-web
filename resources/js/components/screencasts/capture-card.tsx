import { ImageOffIcon, KeyboardIcon, MouseIcon } from 'lucide-react';
import CapturePreviewDialog from '@/components/screencasts/capture-preview-dialog';
import { Checkbox } from '@/components/ui/checkbox';
import { cn } from '@/lib/utils';
import type { CaptureGroup } from '@/types/screencasts';

function formatTime(capturedAt: string, timezone: string): string {
    return new Intl.DateTimeFormat('en-GB', {
        hour: '2-digit',
        minute: '2-digit',
        hour12: false,
        timeZone: timezone,
    }).format(new Date(capturedAt));
}

function ActivityBar({
    icon: Icon,
    percent,
    label,
}: Readonly<{
    icon: typeof KeyboardIcon;
    percent: number | null;
    label: string;
}>) {
    return (
        <div
            className="flex items-center gap-1"
            aria-label={`${label} activity${percent === null ? ': no data' : `: ${percent}%`}`}
        >
            <Icon className="size-3.5 shrink-0 text-slate-400 dark:text-slate-500" />
            <div className="h-1.5 w-10 overflow-hidden rounded-full bg-slate-200 dark:bg-slate-700">
                <div
                    className="h-full rounded-full bg-indigo-500 dark:bg-indigo-400"
                    style={{ width: `${percent ?? 0}%` }}
                />
            </div>
        </div>
    );
}

type Props = Readonly<{
    group: CaptureGroup;
    timezone: string;
    multiDisplaySpan: string;
    selectedIds: ReadonlySet<number>;
    selectable: boolean;
    onSelectChange: (captureIds: number[], selected: boolean) => void;
}>;

export default function CaptureCard({
    group,
    timezone,
    multiDisplaySpan,
    selectedIds,
    selectable,
    onSelectChange,
}: Props) {
    const { captures } = group;
    const multiDisplay = captures.length > 1;
    const captureIds = captures.map((capture) => capture.id);
    const selectedCount = captureIds.filter((id) => selectedIds.has(id)).length;
    const checked: boolean | 'indeterminate' =
        selectedCount === 0
            ? false
            : selectedCount === captureIds.length
              ? true
              : 'indeterminate';
    const time = formatTime(group.capturedAt, timezone);

    return (
        <div
            className={cn(
                'group relative overflow-hidden rounded-lg border border-slate-200 bg-white dark:border-slate-700 dark:bg-slate-900',
                multiDisplay && multiDisplaySpan,
            )}
        >
            {selectable && (
                <div className="absolute top-2 right-2 z-10">
                    <Checkbox
                        checked={checked}
                        onCheckedChange={(next) =>
                            onSelectChange(captureIds, next === true)
                        }
                        aria-label="Select capture"
                    />
                </div>
            )}

            <div
                className={cn(
                    'flex w-full items-center justify-center bg-slate-100 dark:bg-slate-800',
                    multiDisplay ? 'gap-0.5' : 'aspect-video',
                )}
                style={
                    multiDisplay
                        ? { aspectRatio: `${16 * captures.length} / 9` }
                        : undefined
                }
            >
                {captures.map((capture, position) =>
                    capture.thumbnailUrl ? (
                        <CapturePreviewDialog
                            key={capture.id}
                            imageUrl={capture.thumbnailUrl}
                            capturedAt={capture.capturedAt}
                            timezone={timezone}
                        >
                            <button
                                type="button"
                                aria-label={
                                    multiDisplay
                                        ? `Preview screen ${position + 1} of the capture from ${time}`
                                        : `Preview capture from ${time}`
                                }
                                className="relative min-w-0 flex-1 cursor-zoom-in self-stretch focus-visible:ring-[3px] focus-visible:ring-ring/50 focus-visible:outline-none focus-visible:ring-inset"
                            >
                                <img
                                    src={capture.thumbnailUrl}
                                    alt=""
                                    className={cn(
                                        'absolute inset-0 size-full object-cover',
                                    )}
                                    loading="lazy"
                                />
                            </button>
                        </CapturePreviewDialog>
                    ) : (
                        <ImageOffIcon
                            key={capture.id}
                            className="size-8 text-slate-300 dark:text-slate-600"
                        />
                    ),
                )}
            </div>

            <div className="flex items-center justify-between gap-4 p-2">
                <span className="font-mono text-xs whitespace-nowrap text-slate-500 dark:text-slate-400">
                    {time}
                </span>

                <div className="flex items-center gap-2">
                    <ActivityBar
                        icon={KeyboardIcon}
                        percent={captures[0].keyboardActivityPercent}
                        label="Keyboard"
                    />
                    <ActivityBar
                        icon={MouseIcon}
                        percent={captures[0].mouseActivityPercent}
                        label="Mouse"
                    />
                </div>
            </div>
        </div>
    );
}
