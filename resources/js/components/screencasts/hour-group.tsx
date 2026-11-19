import { Trash2 } from 'lucide-react';
import CaptureCard from '@/components/screencasts/capture-card';
import DeleteCapturesDialog, {
    DANGER_TRIGGER_CLASS_NAME,
} from '@/components/screencasts/delete-captures-dialog';
import type { DeleteContext } from '@/components/screencasts/delete-captures-dialog';
import { Button } from '@/components/ui/button';
import { Checkbox } from '@/components/ui/checkbox';
import { dateTimeFormat } from '@/lib/date-time-format';
import { ZOOM_LEVELS } from '@/lib/screencast-zoom';
import { cn } from '@/lib/utils';
import type { ActivityPeak, CaptureGroup } from '@/types/screencasts';

function formatHourHeading(
    capturedAt: string,
    timezone: string,
    showDate: boolean,
): string {
    const moment = new Date(capturedAt);
    const hour = dateTimeFormat('en-US', {
        hour: 'numeric',
        hour12: true,
        timeZone: timezone,
    })
        .format(moment)
        .toUpperCase();

    if (!showDate) {
        return hour;
    }

    const date = dateTimeFormat('en-GB', {
        weekday: 'short',
        day: 'numeric',
        month: 'short',
        timeZone: timezone,
    }).format(moment);

    return `${date} · ${hour}`;
}

function selectionState(
    captureIds: number[],
    selectedIds: ReadonlySet<number>,
): boolean | 'indeterminate' {
    const selectedCount = captureIds.filter((id) => selectedIds.has(id)).length;

    if (selectedCount === 0) {
        return false;
    }

    return selectedCount === captureIds.length ? true : 'indeterminate';
}

type Props = Readonly<{
    groups: CaptureGroup[];
    timezone: string;
    showDate: boolean;
    zoomLevel: number;
    selectable: boolean;
    selectedIds: ReadonlySet<number>;
    deleteContext: DeleteContext;
    peakFor: (capturedAt: string) => ActivityPeak | undefined;
    onSelectChange: (captureIds: number[], selected: boolean) => void;
    onOpen: (capturedAt: string) => void;
}>;

export default function HourGroup({
    groups,
    timezone,
    showDate,
    zoomLevel,
    selectable,
    selectedIds,
    deleteContext,
    peakFor,
    onSelectChange,
    onOpen,
}: Props) {
    if (groups.length === 0) {
        return null;
    }

    const zoom = ZOOM_LEVELS[zoomLevel];
    const captureIds = groups.flatMap((group) =>
        group.captures.map((capture) => capture.id),
    );
    const groupChecked = selectionState(captureIds, selectedIds);
    const hourHeading = formatHourHeading(
        groups[0].capturedAt,
        timezone,
        showDate,
    );
    const count = groups.length;

    return (
        <section className="grid grid-cols-1 items-start gap-3 pb-4 @min-[768px]:grid-cols-[max-content_minmax(0,1fr)] @min-[768px]:gap-8">
            <div className="flex flex-col items-start gap-2 pt-1">
                <div className="flex items-center gap-3">
                    {selectable && (
                        <Checkbox
                            className="size-5 rounded-[6px] border-input [&_svg]:size-3.5"
                            checked={groupChecked}
                            onCheckedChange={(checked) =>
                                onSelectChange(captureIds, checked !== false)
                            }
                            aria-label={`Select all screencasts at ${hourHeading}`}
                        />
                    )}
                    <h2 className="text-base/6 font-bold whitespace-nowrap text-foreground">
                        {hourHeading}
                    </h2>
                </div>
                <span className="text-[13px]/[18px] font-medium text-muted-foreground">
                    {count === 1 ? '1 screencast' : `${count} screencasts`}
                </span>

                {selectable && groupChecked === true && (
                    <DeleteCapturesDialog
                        {...deleteContext}
                        captureIds={captureIds}
                        count={count}
                        groups={groups}
                        trigger={
                            <Button
                                variant="ghost"
                                size="sm"
                                className={DANGER_TRIGGER_CLASS_NAME}
                            >
                                <Trash2 />
                                Delete {count}
                            </Button>
                        }
                    />
                )}
            </div>

            <div className="@container">
                <div className={cn('grid gap-4', zoom.grid)}>
                    {groups.map((group) => (
                        <CaptureCard
                            key={group.capturedAt}
                            group={group}
                            timezone={timezone}
                            multiDisplaySpan={zoom.multiDisplaySpan}
                            peak={peakFor(group.capturedAt)}
                            checked={selectionState(
                                group.captures.map((capture) => capture.id),
                                selectedIds,
                            )}
                            selectable={selectable}
                            onSelectChange={onSelectChange}
                            onOpen={onOpen}
                        />
                    ))}
                </div>
            </div>
        </section>
    );
}
