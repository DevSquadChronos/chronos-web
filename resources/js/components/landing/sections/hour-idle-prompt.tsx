import { useEffect, useRef } from 'react';
import { Trans, useTranslation } from 'react-i18next';
import { REFUND_TASK } from '@/components/landing/demo-data';
import type { IdleAnswer } from '@/components/landing/sections/hour-ledger-data';
import {
    IDLE_ASK,
    IDLE_FROM,
    RESUME_MINUTE,
} from '@/components/landing/sections/hour-ledger-data';
import { useHourClock } from '@/components/landing/sections/use-hour-clock';

type HourIdlePromptProps = {
    readonly minute: number;
    readonly answer: IdleAnswer;
    readonly onAnswer: (answer: IdleAnswer) => void;
};

const MINI_BUTTON =
    'lp-live-ctl rounded-full border border-(--lp-obj-line) px-3.5 py-1.5 text-[13px] font-bold text-(--lp-obj-ink) hover:border-(--lp-obj-ink-2)';
const MINI_BUTTON_SOLID =
    'lp-live-ctl rounded-full border border-(--lp-readout-solid) bg-(--lp-readout-solid) px-3.5 py-1.5 text-[13px] font-bold text-white';

/** The idle question for an idle minute: before it is asked, the question itself, then the answer given. */
export default function HourIdlePrompt({
    minute,
    answer,
    onAnswer,
}: HourIdlePromptProps) {
    const { t } = useTranslation();
    const clock = useHourClock();
    const boxRef = useRef<HTMLDivElement>(null);
    const focusAfterAnswerRef = useRef(false);

    useEffect(() => {
        if (!focusAfterAnswerRef.current) {
            return;
        }

        focusAfterAnswerRef.current = false;
        (boxRef.current?.querySelector('button') ?? boxRef.current)?.focus();
    }, [answer]);

    const answerIdle = (next: IdleAnswer) => {
        focusAfterAnswerRef.current = true;
        onAnswer(next);
    };

    const isAsking = answer === null && minute >= IDLE_ASK;

    return (
        <div
            ref={boxRef}
            tabIndex={-1}
            className="flex flex-col gap-2.5 rounded-xl border border-[rgba(167,123,224,0.4)] bg-[rgba(241,235,248,0.08)] p-3.5 outline-none"
            role={isAsking ? 'group' : undefined}
            aria-label={isAsking ? t('Idle question') : undefined}
        >
            {isAsking && (
                <>
                    <strong className="text-base">
                        {t('Are you still working?')}
                    </strong>
                    <p className="text-[13px] text-(--lp-obj-ink-2)">
                        {t(
                            'No input since {{since}}. This organization asks after 5 idle minutes. Your answer decides what happens to those minutes.',
                            { since: clock(IDLE_FROM) },
                        )}
                    </p>
                    <div className="flex flex-wrap gap-2">
                        <button
                            type="button"
                            className={MINI_BUTTON_SOLID}
                            onClick={() => answerIdle('working')}
                        >
                            {t('Working', { context: 'idle' })}
                        </button>
                        <button
                            type="button"
                            className={MINI_BUTTON}
                            onClick={() => answerIdle('not')}
                        >
                            {t('Not working', { context: 'idle' })}
                        </button>
                    </div>
                </>
            )}

            {answer === null && !isAsking && (
                <p className="text-[13px] text-(--lp-obj-ink-2)">
                    {t(
                        'Idle since {{since}}. Chronos asks at {{ask}}. Move to {{ask}} to answer.',
                        { since: clock(IDLE_FROM), ask: clock(IDLE_ASK) },
                    )}
                </p>
            )}

            {answer !== null && (
                <>
                    <p className="text-[13px] text-(--lp-obj-ink-2)">
                        {answer === 'working' ? (
                            <Trans
                                i18nKey="You answered <b>Working</b>. The idle minutes stay on {{task}}."
                                values={{ task: REFUND_TASK.key }}
                                components={{ b: <b /> }}
                            />
                        ) : (
                            <Trans
                                i18nKey="You answered <b>Not working</b>. The timer paused and the idle minutes came off the record. You started it again at {{time}}."
                                values={{ time: clock(RESUME_MINUTE) }}
                                components={{ b: <b /> }}
                            />
                        )}
                    </p>
                    <div className="flex flex-wrap gap-2">
                        <button
                            type="button"
                            className={MINI_BUTTON}
                            onClick={() => answerIdle(null)}
                        >
                            {t('Ask again')}
                        </button>
                    </div>
                </>
            )}
        </div>
    );
}
