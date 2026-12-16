import { useEffect, useRef } from 'react';
import { Trans, useTranslation } from 'react-i18next';
import type {
    IdleAnswer,
    ScreencastInterval,
} from '@/components/landing/sections/hour-ledger-data';
import {
    HOUR_START_MINUTE,
    IDLE_ASK,
    IDLE_COUNT,
    IDLE_FROM,
    LEDGER_MINUTES,
    TASK_B_KEY,
    screencastMinutes,
    shownKind,
} from '@/components/landing/sections/hour-ledger-data';
import HourScreencastArt from '@/components/landing/sections/hour-screencast-art';
import { CLOCK_FORMAT, workdayDate } from '@/components/landing/workday/time';
import { useFormat } from '@/lib/format';
import { cn } from '@/lib/utils';

type HourReadoutProps = {
    readonly minute: number;
    readonly interval: ScreencastInterval;
    readonly answer: IdleAnswer;
    readonly blurred: boolean;
    readonly onAnswer: (answer: IdleAnswer) => void;
    readonly onToggleBlur: () => void;
};

const MINI_BUTTON =
    'lp-live-ctl rounded-full border border-(--lp-obj-line) px-3.5 py-1.5 text-[13px] font-bold text-(--lp-obj-ink) hover:border-(--lp-obj-ink-2)';
const MINI_BUTTON_SOLID =
    'lp-live-ctl rounded-full border border-[#53f4ff] bg-[#53f4ff] px-3.5 py-1.5 text-[13px] font-bold text-[#0e172a]';
const IDLE_BOX =
    'flex flex-col gap-2.5 rounded-xl border border-[rgba(83,244,255,0.4)] bg-[rgba(241,235,248,0.08)] p-3.5';

/** The dark "Minute detail" panel: what Chronos kept for the selected minute. */
export default function HourReadout({
    minute,
    interval,
    answer,
    blurred,
    onAnswer,
    onToggleBlur,
}: HourReadoutProps) {
    const { t } = useTranslation();
    const format = useFormat();
    const idleRef = useRef<HTMLDivElement>(null);
    const focusIdleRef = useRef(false);

    useEffect(() => {
        if (focusIdleRef.current) {
            focusIdleRef.current = false;
            idleRef.current?.querySelector('button')?.focus();
        }
    }, [answer]);

    const clock = (value: number) =>
        format.date(workdayDate(HOUR_START_MINUTE + value), CLOCK_FORMAT);

    const answerIdle = (next: IdleAnswer) => {
        focusIdleRef.current = true;
        onAnswer(next);
    };

    const entry = LEDGER_MINUTES[minute];
    const kind = shownKind(entry, answer);
    const activity = kind === 'gone' ? 0 : entry.activity;
    const shot = screencastMinutes(interval, answer).findLast(
        (shotMinute) => shotMinute <= minute,
    );

    const task = (() => {
        if (kind === 'gone') {
            return t('Removed, marked as not working');
        }

        return kind === 'idle'
            ? t('{{task}} (idle)', { task: entry.task })
            : entry.task;
    })();

    const app = (() => {
        switch (entry.app.type) {
            case 'meeting':
                return t('{{app}} meeting', { app: entry.app.name });
            case 'none':
                return t('No input');
            default:
                return entry.app.name;
        }
    })();

    const subtitle = (() => {
        switch (entry.kind) {
            case 'meet':
                return t('Calendar event, meeting app detected');
            case 'idle':
                return t('No keyboard or mouse input');
            default:
                return t('Recorded by Chronos for macOS');
        }
    })();

    const minutes = (value: number) =>
        format.number(value, {
            style: 'unit',
            unit: 'minute',
            unitDisplay: 'narrow',
        });

    const total = (() => {
        if (answer === null) {
            return t('{{tracked}} + {{idle}} idle', {
                tracked: minutes(60 - IDLE_COUNT),
                idle: minutes(IDLE_COUNT),
            });
        }

        return minutes(answer === 'working' ? 60 : 60 - IDLE_COUNT);
    })();

    const idlePanel = (() => {
        if (entry.kind !== 'idle') {
            return null;
        }

        if (answer === null && minute >= IDLE_ASK) {
            return (
                <div
                    className={IDLE_BOX}
                    role="group"
                    aria-label={t('Idle question')}
                >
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
                </div>
            );
        }

        if (answer === null) {
            return (
                <div className={IDLE_BOX}>
                    <p className="text-[13px] text-(--lp-obj-ink-2)">
                        {t(
                            'Idle since {{since}}. Chronos asks at {{ask}}. Move to {{ask}} to answer.',
                            { since: clock(IDLE_FROM), ask: clock(IDLE_ASK) },
                        )}
                    </p>
                </div>
            );
        }

        return (
            <div className={IDLE_BOX}>
                <p className="text-[13px] text-(--lp-obj-ink-2)">
                    {answer === 'working' ? (
                        <Trans
                            i18nKey="You answered <b>Working</b>. The idle minutes stay on {{task}}."
                            values={{ task: TASK_B_KEY }}
                            components={{ b: <b /> }}
                        />
                    ) : (
                        <Trans
                            i18nKey="You answered <b>Not working</b>. The idle minutes came off the record, with their screencasts."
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
            </div>
        );
    })();

    return (
        <aside
            className="lp-hour-readout flex min-w-0 flex-col gap-[18px] rounded-(--lp-r-lg) bg-(--lp-obj-bg) p-[clamp(18px,2.4vw,26px)] text-(--lp-obj-ink)"
            aria-label={t('Minute detail')}
        >
            <div aria-live="polite">
                <div className="font-mono text-[clamp(44px,5vw,60px)] leading-none tracking-[-0.04em] text-white tabular-nums">
                    {clock(minute)}
                </div>
                <p className="mt-1.5 text-sm text-(--lp-obj-ink-2)">
                    {subtitle}
                </p>
            </div>
            <dl className="m-0 border-t border-(--lp-obj-line) text-sm">
                <div className="grid grid-cols-[84px_minmax(0,1fr)] gap-3 border-b border-(--lp-obj-line) py-2.5">
                    <dt className="font-semibold text-(--lp-obj-ink-2)">
                        {t('Timer')}
                    </dt>
                    <dd className="m-0 min-w-0 font-bold wrap-anywhere">
                        {task}
                    </dd>
                </div>
                <div className="grid grid-cols-[84px_minmax(0,1fr)] gap-3 border-b border-(--lp-obj-line) py-2.5">
                    <dt className="font-semibold text-(--lp-obj-ink-2)">
                        {t('Activity')}
                    </dt>
                    <dd className="m-0 flex min-w-0 items-center gap-2.5 font-bold">
                        <span className="font-mono tabular-nums">
                            {format.number(activity / 100, {
                                style: 'percent',
                            })}
                        </span>
                        <span className="h-1.5 max-w-[120px] flex-1 overflow-hidden rounded-[3px] bg-[rgba(241,235,248,0.14)]">
                            <span
                                className="block h-full rounded-[3px] bg-[#53f4ff]"
                                style={{ width: `${activity}%` }}
                            />
                        </span>
                    </dd>
                </div>
                <div className="grid grid-cols-[84px_minmax(0,1fr)] gap-3 border-b border-(--lp-obj-line) py-2.5">
                    <dt className="font-semibold text-(--lp-obj-ink-2)">
                        {t('Detected')}
                    </dt>
                    <dd className="m-0 min-w-0 font-bold wrap-anywhere">
                        {app}
                    </dd>
                </div>
            </dl>
            {idlePanel && <div ref={idleRef}>{idlePanel}</div>}
            <div className="grid gap-2">
                <div className="relative aspect-[16/10] max-w-full overflow-hidden rounded-[10px] bg-[rgba(241,235,248,0.1)]">
                    {shot !== undefined && (
                        <div
                            className={cn(
                                'absolute inset-0',
                                blurred &&
                                    'scale-[1.06] blur-[7px] saturate-[.8]',
                            )}
                        >
                            <HourScreencastArt minute={shot} />
                        </div>
                    )}
                </div>
                <p className="text-[13px] text-(--lp-obj-ink-2)">
                    {(() => {
                        if (shot === undefined) {
                            return t('No screencast yet this hour');
                        }

                        return blurred
                            ? t('Screencast {{time}}, blurred for viewers', {
                                  time: clock(shot),
                              })
                            : t('Screencast {{time}}', { time: clock(shot) });
                    })()}
                </p>
            </div>
            <div className="flex items-center justify-between gap-3 text-[13px] text-(--lp-obj-ink-2)">
                <span id="hour-blur-label">
                    {t('Blur screencasts (admin setting)')}
                </span>
                <button
                    type="button"
                    role="switch"
                    aria-checked={blurred}
                    aria-labelledby="hour-blur-label"
                    className="lp-hour-switch lp-live-ctl"
                    onClick={onToggleBlur}
                />
            </div>
            <div className="flex items-baseline justify-between gap-3 text-sm text-(--lp-obj-ink-2)">
                <span>{t('Tracked this hour')}</span>
                <span className="font-mono text-xl text-white tabular-nums">
                    {total}
                </span>
            </div>
        </aside>
    );
}
