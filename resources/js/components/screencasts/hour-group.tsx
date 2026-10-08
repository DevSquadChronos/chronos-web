import CaptureCard from '@/components/screencasts/capture-card';
import { Checkbox } from '@/components/ui/checkbox';
import { ZOOM_LEVELS } from '@/lib/screencast-zoom';
import { cn } from '@/lib/utils';
import type { CaptureGroup } from '@/types/screencasts';

function formatHourHeading(capturedAt: string, timezone: string): string {
    return new Intl.DateTimeFormat('en-US', {
        hour: 'numeric',
        hour12: true,
        timeZone: timezone,
    })
        .format(new Date(capturedAt))
        .toUpperCase();
}

function formatGroupDate(capturedAt: string, timezone: string): string {
    return new Intl.DateTimeFormat('en-US', {
        month: 'short',
        day: 'numeric',
        year: 'numeric',
        timeZone: timezone,
    }).format(new Date(capturedAt));
}

type Props = Readonly<{
    groups: CaptureGroup[];
    timezone: string;
    zoomLevel: number;
    selectable: boolean;
    selectedIds: ReadonlySet<number>;
    onSelectChange: (captureIds: number[], selected: boolean) => void;
}>;

export default function HourGroup({
    groups,
    timezone,
    zoomLevel,
    selectable,
    selectedIds,
    onSelectChange,
}: Props) {
    if (groups.length === 0) {
        return null;
    }

    const zoom = ZOOM_LEVELS[zoomLevel];
    const captureIds = groups.flatMap((group) =>
        group.captures.map((capture) => capture.id),
    );
    const selectedCount = captureIds.filter((id) => selectedIds.has(id)).length;
    const groupChecked: boolean | 'indeterminate' =
        selectedCount === 0
            ? false
            : selectedCount === captureIds.length
              ? true
              : 'indeterminate';

    return (
        <section className="flex flex-col gap-3">
            <div className="flex items-center gap-2">
                {selectable && (
                    <Checkbox
                        checked={groupChecked}
                        onCheckedChange={(checked) =>
                            onSelectChange(captureIds, checked !== false)
                        }
                        aria-label="Select all captures in this hour"
                    />
                )}
                <h2 className="text-sm font-semibold text-slate-900 dark:text-slate-100">
                    {formatHourHeading(groups[0].capturedAt, timezone)}
                </h2>
                <span className="text-xs text-slate-400 dark:text-slate-500">
                    {formatGroupDate(groups[0].capturedAt, timezone)}
                </span>
            </div>

            <div className={cn('grid gap-3', zoom.grid)}>
                {groups.map((group) => (
                    <CaptureCard
                        key={group.capturedAt}
                        group={group}
                        timezone={timezone}
                        multiDisplaySpan={zoom.multiDisplaySpan}
                        selectedIds={selectedIds}
                        selectable={selectable}
                        onSelectChange={onSelectChange}
                    />
                ))}
            </div>
        </section>
    );
}
