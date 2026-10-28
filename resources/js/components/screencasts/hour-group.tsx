import { Trash2 } from 'lucide-react';
import CaptureCard from '@/components/screencasts/capture-card';
import DeleteCapturesDialog, {
    DANGER_TRIGGER_CLASS_NAME,
} from '@/components/screencasts/delete-captures-dialog';
import type { DeleteContext } from '@/components/screencasts/delete-captures-dialog';
import { Button } from '@/components/ui/button';
import { Checkbox } from '@/components/ui/checkbox';
import { ZOOM_LEVELS } from '@/lib/screencast-zoom';
import { cn } from '@/lib/utils';
import type { ActivityPeak, CaptureGroup } from '@/types/screencasts';

function formatHourHeading(capturedAt: string, timezone: string): string {
    return new Intl.DateTimeFormat('en-US', {
        hour: 'numeric',
        hour12: true,
        timeZone: timezone,
    })
        .format(new Date(capturedAt))
        .toUpperCase();
}

type Props = Readonly<{
    groups: CaptureGroup[];
    timezone: string;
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
    const selectedCount = captureIds.filter((id) => selectedIds.has(id)).length;
    const groupChecked: boolean | 'indeterminate' =
        selectedCount === 0
            ? false
            : selectedCount === captureIds.length
              ? true
              : 'indeterminate';
    const hourHeading = formatHourHeading(groups[0].capturedAt, timezone);
    const count = groups.length;

    return (
        <section className="grid grid-cols-1 items-start gap-3 pb-1 @min-[768px]:grid-cols-[max-content_minmax(0,1fr)] @min-[768px]:gap-8">
            <div className="flex flex-col items-start gap-1.5 pt-1 @min-[768px]:w-24">
                <div className="flex items-center gap-2">
                    {selectable && (
                        <Checkbox
                            className="size-5 rounded-[6px] [&_svg]:size-3.5"
                            checked={groupChecked}
                            onCheckedChange={(checked) =>
                                onSelectChange(captureIds, checked !== false)
                            }
                            aria-label={`Select all screencasts at ${hourHeading}`}
                        />
                    )}
                    <h2 className="text-base font-semibold whitespace-nowrap">
                        {hourHeading}
                    </h2>
                </div>
                <span className="text-xs text-muted-foreground">
                    {count === 1 ? '1 screencast' : `${count} screencasts`}
                </span>

                {selectable && groupChecked === true && (
                    <DeleteCapturesDialog
                        {...deleteContext}
                        captureIds={captureIds}
                        count={count}
                        removedSeconds={groups.reduce(
                            (total, group) =>
                                total + group.captures[0].durationSeconds,
                            0,
                        )}
                        trigger={
                            <Button
                                variant="ghost"
                                size="xs"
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
                <div className={cn('grid gap-3', zoom.grid)}>
                    {groups.map((group) => (
                        <CaptureCard
                            key={group.capturedAt}
                            group={group}
                            timezone={timezone}
                            multiDisplaySpan={zoom.multiDisplaySpan}
                            peak={peakFor(group.capturedAt)}
                            selectedIds={selectedIds}
                            selectable={selectable}
                            onSelectChange={onSelectChange}
                            onOpen={() => onOpen(group.capturedAt)}
                        />
                    ))}
                </div>
            </div>
        </section>
    );
}
