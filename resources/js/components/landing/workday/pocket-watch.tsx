import { useCallback, useRef } from 'react';
import { useTranslation } from 'react-i18next';
import { paintClockHands } from '@/components/landing/workday/dock-state';
import { progressBetween } from '@/components/landing/workday/time';
import {
    DAY_END_MINUTE,
    DAY_START_MINUTE,
    useWorkdayFrame,
} from '@/components/landing/workday/workday-context';
import watchLid from '@/images/landing/watch-lid.webp';

const TICKS = Array.from({ length: 60 }, (_, step) => ({
    angle: step * 6,
    isHour: step % 5 === 0,
}));

const NUMERALS = [12, 1, 2, 3, 4, 5, 7, 8, 9, 10, 11].map((hour) => {
    const radians = ((hour % 12) * Math.PI) / 6;

    return {
        hour,
        left: `${(50 + Math.sin(radians) * 35).toFixed(3)}%`,
        top: `${(50 - Math.cos(radians) * 35).toFixed(3)}%`,
    };
});

const easeInOutCubic = (value: number) =>
    value < 0.5 ? 4 * value * value * value : 1 - (-2 * value + 2) ** 3 / 2;

/**
 * The 3D pocket watch in the workday dock. Hands follow the scroll minute; it turns to face the
 * viewer in the morning (07:30 → 09:20), its lid closes in the evening (18:40 → 20:50) and it
 * settles until the end of the day (20:50 → 21:30). The idle sway and the second hand are CSS
 * animations (resources/css/landing/dock.css), off when the visitor asks for less motion.
 * Decorative.
 */
export default function PocketWatch() {
    const { t } = useTranslation();
    const watchRef = useRef<HTMLDivElement>(null);
    const lidRef = useRef<HTMLDivElement>(null);
    const lidOutRef = useRef<HTMLDivElement>(null);
    const lidInRef = useRef<HTMLDivElement>(null);
    const hourHandRef = useRef<HTMLDivElement>(null);
    const minuteHandRef = useRef<HTMLDivElement>(null);
    const isShut = useRef(false);

    useWorkdayFrame(
        useCallback((minute: number) => {
            paintClockHands(hourHandRef.current, minuteHandRef.current, minute);

            const watch = watchRef.current;
            const lid = lidRef.current;

            if (!watch || !lid) {
                return;
            }

            /** 0 while tilted away, 1 once it faces the viewer. */
            const front = easeInOutCubic(
                progressBetween(minute, DAY_START_MINUTE, 560),
            );
            /** 0 with the lid open, 1 once it is shut. */
            const closed = easeInOutCubic(progressBetween(minute, 1120, 1250));
            /** Final drop after closing. */
            const settle =
                1 - (1 - progressBetween(minute, 1250, DAY_END_MINUTE)) ** 3;

            if (closed > 0.97 && !isShut.current) {
                isShut.current = true;
                watch.classList.add('pk-shut');
            } else if (closed < 0.9 && isShut.current) {
                isShut.current = false;
                watch.classList.remove('pk-shut');
            }

            const lidAngle = -135 * (1 - closed);
            const showInside = lidAngle < -90;

            lid.style.transform = `translateZ(1px) rotateY(${lidAngle}deg)`;

            if (lidOutRef.current && lidInRef.current) {
                lidOutRef.current.style.visibility = showInside
                    ? 'hidden'
                    : 'visible';
                lidInRef.current.style.visibility = showInside
                    ? 'visible'
                    : 'hidden';
            }

            watch.style.transform =
                `translateX(${30 * (1 - closed)}%) translateY(${-4 * settle}%) ` +
                `rotateX(${10 * (1 - front) + 14 * settle}deg) rotateY(${26 * (1 - front)}deg) ` +
                `rotateZ(${-14 * (1 - front) - 8 * settle}deg) scale(${1 - 0.1 * settle})`;
        }, []),
    );

    return (
        <div className="lp-watch">
            <div
                ref={watchRef}
                className="pk-watch"
                style={{
                    transform:
                        'translateX(30%) rotateX(10deg) rotateY(26deg) rotateZ(-14deg)',
                }}
            >
                <div className="pk-sway">
                    <div className="pk-bow" />
                    <div className="pk-crown" />
                    <div className="pk-case" />
                    <div className="pk-bezel" />
                    <div className="pk-dial">
                        {TICKS.map(({ angle, isHour }) => (
                            <i
                                key={angle}
                                className={
                                    isHour ? 'pk-tick pk-tick-hour' : 'pk-tick'
                                }
                                style={{ transform: `rotate(${angle}deg)` }}
                            />
                        ))}
                        {NUMERALS.map(({ hour, left, top }) => (
                            <span
                                key={hour}
                                className="pk-numeral"
                                style={{ left, top }}
                            >
                                {hour}
                            </span>
                        ))}
                        <span className="pk-brand">Chronos</span>
                        <div className="pk-sub">
                            <div className="pk-hand pk-hand-second" />
                            <div className="pk-cap" />
                        </div>
                        <div
                            ref={hourHandRef}
                            className="pk-hand pk-hand-hour"
                            style={{ transform: 'rotate(225deg)' }}
                        />
                        <div
                            ref={minuteHandRef}
                            className="pk-hand pk-hand-minute"
                            style={{ transform: 'rotate(180deg)' }}
                        />
                        <div className="pk-cap" />
                    </div>
                    <div className="pk-glass" />
                    <div className="pk-hinge" />
                    <div
                        ref={lidRef}
                        className="pk-lid"
                        style={{
                            transform: 'translateZ(1px) rotateY(-135deg)',
                        }}
                    >
                        <div className="pk-lid-rim" />
                        <div
                            ref={lidOutRef}
                            className="pk-lid-out"
                            style={{ visibility: 'hidden' }}
                        >
                            <img
                                src={watchLid}
                                alt=""
                                decoding="async"
                                loading="lazy"
                            />
                            <span className="pk-glint" />
                        </div>
                        <div ref={lidInRef} className="pk-lid-in">
                            <div className="pk-engraving">
                                <b>Chronos</b>
                                <i />
                                <span>{t('Every hour, accounted for.')}</span>
                            </div>
                        </div>
                    </div>
                    <div className="pk-pulse" />
                </div>
            </div>
        </div>
    );
}
