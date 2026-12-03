import { ImageOffIcon } from 'lucide-react';
import { useTranslation } from 'react-i18next';
import ActivityBar from '@/components/screencasts/activity-bar';
import { Checkbox } from '@/components/ui/checkbox';
import { dateTimeFormat } from '@/lib/date-time-format';
import { useFormat } from '@/lib/format';
import { cn } from '@/lib/utils';
import type { ActivityPeak, CaptureGroup } from '@/types/screencasts';

type Props = Readonly<{
    group: CaptureGroup;
    timezone: string;
    multiDisplaySpan: string;
    peak: ActivityPeak | undefined;
    checked: boolean | 'indeterminate';
    selectable: boolean;
    onSelectChange: (captureIds: number[], selected: boolean) => void;
    onOpen: (capturedAt: string) => void;
}>;

export default function CaptureCard({
    group,
    timezone,
    multiDisplaySpan,
    peak,
    checked,
    selectable,
    onSelectChange,
    onOpen,
}: Props) {
    const { t } = useTranslation();
    const { locale } = useFormat();
    const { captures } = group;
    const multiDisplay = captures.length > 1;
    const captureIds = captures.map((capture) => capture.id);
    const time = dateTimeFormat(locale, {
        hour: 'numeric',
        minute: '2-digit',
        timeZone: timezone,
    }).format(new Date(group.capturedAt));
    const [primary] = captures;
    const open = () => onOpen(group.capturedAt);

    return (
        <div
            className={cn(
                'group relative overflow-hidden rounded-2xl border border-border bg-card transition-[border-color,box-shadow] hover:border-input',
                multiDisplay && multiDisplaySpan,
                checked === true &&
                    'border-ring ring-[3px] ring-ring/25 hover:border-ring',
            )}
        >
            {selectable && (
                <div className="absolute top-3 right-3 z-10 flex rounded-[6px] bg-card p-1">
                    <Checkbox
                        className="size-5 rounded-[6px] border-input [&_svg]:size-3.5"
                        checked={checked}
                        onCheckedChange={(next) =>
                            onSelectChange(captureIds, next === true)
                        }
                        aria-label={t('Select screencast from {{time}}', {
                            time,
                        })}
                    />
                </div>
            )}

            <div
                className={cn(
                    'flex w-full items-center justify-center border-b border-border bg-muted',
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
                            onClick={open}
                            aria-label={
                                multiDisplay
                                    ? t(
                                          'Preview screen {{position}} of the capture from {{time}}',
                                          {
                                              position: position + 1,
                                              time,
                                          },
                                      )
                                    : t('Preview capture from {{time}}', {
                                          time,
                                      })
                            }
                            className="relative min-w-0 flex-1 cursor-zoom-in self-stretch focus-visible:ring-[3px] focus-visible:ring-ring/50 focus-visible:outline-none focus-visible:ring-inset"
                        >
                            <img
                                src={capture.thumbnailUrl}
                                alt=""
                                className="absolute inset-0 size-full object-cover"
                                loading="lazy"
                                decoding="async"
                            />
                        </button>
                    ) : (
                        <button
                            key={capture.id}
                            type="button"
                            onClick={open}
                            aria-label={t('Preview capture from {{time}}', {
                                time,
                            })}
                            className="flex min-w-0 flex-1 cursor-zoom-in items-center justify-center self-stretch focus-visible:ring-[3px] focus-visible:ring-ring/50 focus-visible:outline-none focus-visible:ring-inset"
                        >
                            <ImageOffIcon className="size-8 text-muted-foreground" />
                        </button>
                    ),
                )}
            </div>

            <div className="mt-4 flex flex-col gap-2 px-4 pt-3 pb-4">
                <span className="text-sm/5 font-semibold text-foreground tabular-nums">
                    {time}
                </span>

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
