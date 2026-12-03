import { MinusIcon, PlusIcon } from 'lucide-react';
import { useTranslation } from 'react-i18next';
import { useFormat } from '@/lib/format';
import { cn } from '@/lib/utils';

type Props = {
    /** Hours off, null for the whole day. */
    readonly hours: number | null;
    /** Expected hours of a working day, the most that can be requested. */
    readonly maxHours: number;
    readonly onChange: (hours: number | null) => void;
};

const STEP = 0.5;

const OPTION_CLASSES =
    'rounded-lg px-3 py-2 text-sm transition-colors focus-visible:ring-2 focus-visible:ring-ring focus-visible:outline-none';

const STEP_BUTTON_CLASSES =
    'flex size-9 items-center justify-center rounded-full border border-input bg-card text-foreground transition-colors hover:bg-accent focus-visible:ring-2 focus-visible:ring-ring focus-visible:outline-none disabled:pointer-events-none disabled:opacity-40';

export default function DayPortionPicker({ hours, maxHours, onChange }: Props) {
    const { t } = useTranslation();
    const { duration } = useFormat();
    const isPartial = hours !== null;
    const clamp = (value: number) => Math.min(maxHours, Math.max(STEP, value));

    return (
        <div className="grid gap-3">
            <div
                role="radiogroup"
                aria-label={t('How much of the day')}
                className="grid grid-cols-2 gap-1 rounded-xl bg-muted p-1"
            >
                <button
                    type="button"
                    role="radio"
                    aria-checked={!isPartial}
                    onClick={() => onChange(null)}
                    className={cn(
                        OPTION_CLASSES,
                        !isPartial
                            ? 'bg-card font-semibold text-foreground shadow-sm'
                            : 'text-muted-foreground hover:text-foreground',
                    )}
                >
                    {t('Full day')}
                </button>
                <button
                    type="button"
                    role="radio"
                    aria-checked={isPartial}
                    onClick={() => onChange(clamp(maxHours / 2))}
                    className={cn(
                        OPTION_CLASSES,
                        isPartial
                            ? 'bg-card font-semibold text-foreground shadow-sm'
                            : 'text-muted-foreground hover:text-foreground',
                    )}
                >
                    {t('Part of day')}
                </button>
            </div>

            {isPartial && (
                <div className="flex items-center justify-between gap-4 rounded-xl border border-border px-3 py-2">
                    <button
                        type="button"
                        aria-label={t('Remove 30 minutes')}
                        disabled={hours <= STEP}
                        onClick={() => onChange(clamp(hours - STEP))}
                        className={STEP_BUTTON_CLASSES}
                    >
                        <MinusIcon className="size-4" />
                    </button>

                    <output
                        aria-live="polite"
                        className="text-lg font-semibold text-foreground tabular-nums"
                    >
                        {duration(hours * 3600, 'compact')}
                    </output>

                    <button
                        type="button"
                        aria-label={t('Add 30 minutes')}
                        disabled={hours >= maxHours}
                        onClick={() => onChange(clamp(hours + STEP))}
                        className={STEP_BUTTON_CLASSES}
                    >
                        <PlusIcon className="size-4" />
                    </button>
                </div>
            )}
        </div>
    );
}
