import { useState } from 'react';
import { useTranslation } from 'react-i18next';
import { TASKS, projectOf } from '@/components/landing/mocks/data';
import { useIsClient } from '@/hooks/use-is-client';
import { useReducedMotion } from '@/hooks/use-reduced-motion';
import { useTicker } from '@/hooks/use-ticker';
import { cn } from '@/lib/utils';

const TASK = TASKS[0];
const PLACEHOLDER = '--:--:--';

function pad(value: number): string {
    return String(value).padStart(2, '0');
}

function clockLabel(totalSeconds: number): string {
    return `${pad(Math.floor(totalSeconds / 3600))}:${pad(Math.floor(totalSeconds / 60) % 60)}:${pad(totalSeconds % 60)}`;
}

/** A running timer for the first sample task, counting up from its time tracked today. */
export default function HeroTimerCard({
    className,
}: {
    readonly className?: string;
}) {
    const { t } = useTranslation();
    const reducedMotion = useReducedMotion();
    const isClient = useIsClient();
    const [elapsed, setElapsed] = useState(0);

    useTicker(() => setElapsed((seconds) => seconds + 1), 1000, !reducedMotion);

    const label = isClient
        ? clockLabel(TASK.trackedToday + (reducedMotion ? 0 : elapsed))
        : PLACEHOLDER;

    return (
        <figure
            className={cn(
                'rounded-2xl border border-[rgba(212,196,234,.18)] bg-[rgba(17,26,46,.86)] p-2 text-left shadow-[0_30px_60px_-24px_rgba(0,0,0,.7)] backdrop-blur-[14px]',
                className,
            )}
        >
            <figcaption className="flex items-center gap-1.5 px-2 pt-1 pb-2 text-xs font-semibold text-[#C9CBD8]">
                <span className="size-1.5 rounded-full bg-electric shadow-[0_0_8px_rgba(83,244,255,.8)] motion-safe:animate-pulse" />
                {t('Timer')}
            </figcaption>
            <div className="rounded-xl bg-[linear-gradient(160deg,rgba(95,32,135,.5),rgba(20,11,46,.6))] px-4 pt-3.5 pb-4 text-white shadow-[inset_0_0_0_1px_rgba(212,196,234,.14)]">
                <p className="font-mono text-[11px] text-thistle">
                    {TASK.jiraKey}
                </p>
                <p className="mt-1.5 text-[15px] leading-snug font-bold">
                    {TASK.title}
                </p>
                <p className="text-xs text-[#B8BCCB]">{projectOf(TASK).name}</p>
                <div className="mt-3.5 flex items-center justify-between">
                    <span
                        aria-live="off"
                        className="font-mono text-[28px] font-semibold tracking-[-.02em] text-electric tabular-nums"
                    >
                        <span className="sr-only">{t('Time tracked')} </span>
                        {label}
                    </span>
                    <span
                        aria-hidden
                        className="grid size-9 place-items-center rounded-full bg-electric shadow-[0_0_18px_rgba(83,244,255,.5)]"
                    >
                        <span className="size-[11px] rounded-[2px] bg-oxford" />
                    </span>
                </div>
            </div>
        </figure>
    );
}
