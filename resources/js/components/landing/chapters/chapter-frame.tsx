import type { ReactNode } from 'react';
import { useTranslation } from 'react-i18next';
import { CLOCK_FORMAT, workdayDate } from '@/components/landing/workday/time';
import {
    useIsActiveChapter,
    useRegisterChapter,
} from '@/components/landing/workday/workday-context';
import { useFormat } from '@/lib/format';
import { cn } from '@/lib/utils';

type ChapterFrameProps = {
    /** Anchor id, `ch-1` to `ch-7`. */
    readonly id: string;
    /** Minute of the day this chapter happens at (08:42 → 522). */
    readonly minute: number;
    /** Short label next to the time, as an English key. */
    readonly eyebrowKey: string;
    readonly titleKey: string;
    readonly descriptionKey: string;
    /** The product mock-up. */
    readonly children: ReactNode;
};

/**
 * One chapter of the workday: a time-stamped heading panel and its product mock-up. Registers
 * itself with the scroll engine and is marked `data-now` while it crosses the middle of the viewport.
 */
export default function ChapterFrame({
    id,
    minute,
    eyebrowKey,
    titleKey,
    descriptionKey,
    children,
}: ChapterFrameProps) {
    const { t } = useTranslation();
    const format = useFormat();
    const isNow = useIsActiveChapter(id);
    const registerRef = useRegisterChapter(id, minute);
    const headingId = `${id}-title`;

    return (
        <article
            id={id}
            ref={registerRef}
            aria-labelledby={headingId}
            data-now={isNow ? '' : undefined}
            className="group/chapter flex scroll-mt-24 flex-col justify-center gap-6 py-10 lg:min-h-[88vh] lg:gap-8 lg:py-12"
        >
            <div className="max-w-[560px] rounded-[20px] bg-card/95 p-6 text-card-foreground shadow-[0_32px_64px_-32px_rgba(20,11,46,.55),0_0_0_1px_rgba(95,32,135,.08)] backdrop-blur dark:bg-[rgba(17,26,46,.88)] dark:shadow-[0_32px_64px_-24px_rgba(0,0,0,.6),0_0_0_1px_rgba(212,196,234,.12)]">
                <p className="flex items-center gap-2 text-xs font-bold tracking-[.12em] text-brand uppercase">
                    <time
                        className="font-mono tracking-normal tabular-nums"
                        dateTime={format.date(
                            workdayDate(minute),
                            CLOCK_FORMAT,
                        )}
                    >
                        {format.date(workdayDate(minute), CLOCK_FORMAT)}
                    </time>
                    <span aria-hidden>·</span>
                    <span>{t(eyebrowKey)}</span>
                    <span
                        aria-hidden
                        className={cn(
                            'ml-auto size-2 rounded-full bg-electric shadow-[0_0_10px_rgba(83,244,255,.8)] transition-opacity duration-500',
                            isNow ? 'opacity-100' : 'opacity-0',
                        )}
                    />
                </p>
                <h3
                    id={headingId}
                    className="mt-3 text-2xl leading-tight font-extrabold tracking-[-.02em] text-balance sm:text-[28px]"
                >
                    {t(titleKey)}
                </h3>
                <p className="mt-3 leading-relaxed text-pretty text-body">
                    {t(descriptionKey)}
                </p>
            </div>
            <div className="relative max-w-[760px] transition-[opacity,transform] duration-700 ease-out motion-safe:translate-y-6 motion-safe:opacity-60 motion-safe:group-data-now/chapter:translate-y-0 motion-safe:group-data-now/chapter:opacity-100">
                {children}
            </div>
        </article>
    );
}
