import { ImageOffIcon } from 'lucide-react';
import ActivityBar from '@/components/screencasts/activity-bar';
import { Checkbox } from '@/components/ui/checkbox';
import { cn } from '@/lib/utils';
import type { ActivityPeak, CaptureGroup } from '@/types/screencasts';

function formatTime(capturedAt: string, timezone: string): string {
    return new Intl.DateTimeFormat('en-GB', {
        hour: '2-digit',
        minute: '2-digit',
        hour12: false,
        timeZone: timezone,
    }).format(new Date(capturedAt));
}

type Props = Readonly<{
    group: CaptureGroup;
    timezone: string;
    multiDisplaySpan: string;
    peak: ActivityPeak | undefined;
    selectedIds: ReadonlySet<number>;
    selectable: boolean;
    onSelectChange: (captureIds: number[], selected: boolean) => void;
    onOpen: () => void;
}>;

export default function CaptureCard({
    group,
    timezone,
    multiDisplaySpan,
    peak,
    selectedIds,
    selectable,
    onSelectChange,
    onOpen,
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
    const [primary] = captures;

    return (
        <div
            className={cn(
                'group relative overflow-hidden rounded-2xl border border-slate-200 bg-card transition-[border-color,box-shadow] dark:border-slate-700',
                multiDisplay && multiDisplaySpan,
                checked === true &&
                    'border-indigo-500 ring-[3px] ring-indigo-500/25 dark:border-indigo-400 dark:ring-indigo-400/25',
            )}
        >
            {selectable && (
                <div className="absolute top-3 right-3 z-10 flex">
                    <Checkbox
                        className="size-5 rounded-[6px] [&_svg]:size-3.5"
                        checked={checked}
                        onCheckedChange={(next) =>
                            onSelectChange(captureIds, next === true)
                        }
                        aria-label={`Select screencast from ${time}`}
                    />
                </div>
            )}

            <div
                className={cn(
                    'flex w-full items-center justify-center border-b border-slate-200 bg-slate-100 dark:border-slate-700 dark:bg-slate-800',
                    multiDisplay ? 'gap-0.5' : 'aspect-[16/10]',
                )}
                style={
                    multiDisplay
                        ? { aspectRatio: `${16 * captures.length} / 10` }
                        : undefined
                }
            >
                {captures.map((capture, position) =>
                    capture.thumbnailUrl ? (
                        <button
                            key={capture.id}
                            type="button"
                            onClick={onOpen}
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
                                className="absolute inset-0 size-full object-cover"
                                loading="lazy"
                            />
                        </button>
                    ) : (
                        <button
                            key={capture.id}
                            type="button"
                            onClick={onOpen}
                            aria-label={`Preview capture from ${time}`}
                            className="flex min-w-0 flex-1 cursor-zoom-in items-center justify-center self-stretch focus-visible:ring-[3px] focus-visible:ring-ring/50 focus-visible:outline-none focus-visible:ring-inset"
                        >
                            <ImageOffIcon className="size-8 text-slate-300 dark:text-slate-600" />
                        </button>
                    ),
                )}
            </div>

            <div className="flex flex-col gap-2 px-4 pt-3 pb-4">
                <span className="text-sm font-medium tabular-nums">{time}</span>

                <div className="grid grid-cols-2 gap-4">
                    <ActivityBar
                        kind="keyboard"
                        count={primary.keystrokes}
                        peak={peak?.keystrokes ?? null}
                        durationSeconds={primary.durationSeconds}
                    />
                    <ActivityBar
                        kind="mouse"
                        count={primary.mouseMovements}
                        peak={peak?.mouseMovements ?? null}
                        durationSeconds={primary.durationSeconds}
                    />
                </div>
            </div>
        </div>
    );
}
