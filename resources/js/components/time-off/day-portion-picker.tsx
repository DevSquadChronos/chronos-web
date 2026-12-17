import { MinusIcon, PlusIcon } from 'lucide-react';
import { useId } from 'react';
import { useTranslation } from 'react-i18next';
import { Tabs, TabsList, TabsTrigger } from '@/components/ui/tabs';
import { useTimeOffLabels } from '@/hooks/use-time-off-labels';

type Props = {
    /** Whole hours off, null for full days. */
    readonly hours: number | null;
    /** The most whole hours a part of a day may ask for. */
    readonly maxHours: number;
    readonly onChange: (hours: number | null) => void;
};

const STEP = 1;
const DEFAULT_HOURS = 4;

const STEP_BUTTON_CLASSES =
    'flex size-9 items-center justify-center rounded-full border border-input bg-card text-foreground transition-colors hover:bg-accent focus-visible:ring-2 focus-visible:ring-ring focus-visible:outline-none disabled:pointer-events-none disabled:opacity-40';

export function DayPortionToggle({ hours, maxHours, onChange }: Props) {
    const { t } = useTranslation();
    const clamp = (value: number) => Math.min(maxHours, Math.max(STEP, value));

    return (
        <Tabs
            value={hours === null ? 'full' : 'part'}
            onValueChange={(value) =>
                onChange(value === 'full' ? null : clamp(DEFAULT_HOURS))
            }
            className="w-fit"
        >
            <TabsList aria-label={t('How much of the day')} variant="segment">
                <TabsTrigger value="full">{t('Full day')}</TabsTrigger>
                <TabsTrigger value="part">{t('Part of day')}</TabsTrigger>
            </TabsList>
        </Tabs>
    );
}

export function HoursStepper({
    hours,
    maxHours,
    onChange,
}: Props & { readonly hours: number }) {
    const { t } = useTranslation();
    const labels = useTimeOffLabels();
    const labelId = useId();
    const clamp = (value: number) => Math.min(maxHours, Math.max(STEP, value));

    return (
        <div
            role="group"
            aria-labelledby={labelId}
            className="flex items-center justify-between gap-4 rounded-xl border border-border px-3 py-2"
        >
            <span
                id={labelId}
                className="text-sm font-medium text-muted-foreground"
            >
                {t('Hours off')}
            </span>

            <div className="flex items-center gap-3">
                <button
                    type="button"
                    aria-label={t('Remove 1 hour')}
                    disabled={hours <= STEP}
                    onClick={() => onChange(clamp(hours - STEP))}
                    className={STEP_BUTTON_CLASSES}
                >
                    <MinusIcon className="size-4" aria-hidden="true" />
                </button>

                <output
                    aria-live="polite"
                    data-test="time-off-hours"
                    className="min-w-8 text-center text-lg font-semibold text-foreground tabular-nums"
                >
                    {labels.hours(hours * 3600)}
                </output>

                <button
                    type="button"
                    aria-label={t('Add 1 hour')}
                    disabled={hours >= maxHours}
                    onClick={() => onChange(clamp(hours + STEP))}
                    className={STEP_BUTTON_CLASSES}
                >
                    <PlusIcon className="size-4" aria-hidden="true" />
                </button>
            </div>
        </div>
    );
}
