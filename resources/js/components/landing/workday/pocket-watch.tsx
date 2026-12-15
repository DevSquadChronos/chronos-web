import { useCallback, useEffect, useRef } from 'react';
import { useTranslation } from 'react-i18next';
import { useWorkdayFrame } from '@/components/landing/workday/workday-context';
import { useReducedMotion } from '@/hooks/use-reduced-motion';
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

const clamp = (value: number) => Math.min(1, Math.max(0, value));

const progress = (minute: number, from: number, to: number) =>
    clamp((minute - from) / (to - from));

const easeInOutCubic = (value: number) =>
    value < 0.5 ? 4 * value * value * value : 1 - (-2 * value + 2) ** 3 / 2;

type Pose = {
    /** 0 while tilted away, 1 once it faces the viewer (07:30 → 09:20). */
    front: number;
    /** 0 with the lid open, 1 once it is shut (18:40 → 20:50). */
    closed: number;
    /** Final drop after closing (20:50 → 21:40). */
    settle: number;
    /** Seconds since the idle loop started; drives the sway and second hand. */
    seconds: number;
    shut: boolean;
};

/**
 * The 3D pocket watch on the workday rail. Hands follow the scroll minute; it turns to face the
 * viewer in the morning and its lid closes in the evening. A gentle idle sway and the second hand
 * run in one animation frame loop, only while the watch is on screen, the tab is visible and the
 * visitor allows motion. Decorative.
 */
export default function PocketWatch() {
    const { t } = useTranslation();
    const reducedMotion = useReducedMotion();
    const stageRef = useRef<HTMLDivElement>(null);
    const watchRef = useRef<HTMLDivElement>(null);
    const lidRef = useRef<HTMLDivElement>(null);
    const lidOutRef = useRef<HTMLDivElement>(null);
    const lidInRef = useRef<HTMLDivElement>(null);
    const hourHandRef = useRef<HTMLDivElement>(null);
    const minuteHandRef = useRef<HTMLDivElement>(null);
    const secondHandRef = useRef<HTMLDivElement>(null);
    const pose = useRef<Pose>({
        front: 0,
        closed: 0,
        settle: 0,
        seconds: 0,
        shut: false,
    });
    const swayRef = useRef(0);

    const paint = useCallback(() => {
        const watch = watchRef.current;
        const lid = lidRef.current;

        if (!watch || !lid) {
            return;
        }

        const { front, closed, settle, seconds } = pose.current;
        const sway = swayRef.current;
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

        const rotateZ =
            -14 * (1 - front) + Math.sin(seconds * 0.6) * 1.6 * sway;
        const rotateY = 26 * (1 - front) + Math.sin(seconds * 0.45) * 4 * sway;
        const rotateX = 10 * (1 - front) + Math.cos(seconds * 0.5) * 2 * sway;

        watch.style.transform =
            `translateX(${30 * (1 - closed)}%) translateY(${-4 * settle}%) ` +
            `rotateX(${rotateX + 14 * settle}deg) rotateY(${rotateY}deg) ` +
            `rotateZ(${rotateZ - 8 * settle}deg) scale(${1 - 0.1 * settle})`;
    }, []);

    useWorkdayFrame(
        useCallback(
            (minute: number) => {
                hourHandRef.current?.style.setProperty(
                    'transform',
                    `rotate(${minute * 0.5}deg)`,
                );
                minuteHandRef.current?.style.setProperty(
                    'transform',
                    `rotate(${minute * 6}deg)`,
                );

                const current = pose.current;

                current.front = easeInOutCubic(progress(minute, 450, 560));
                current.closed = easeInOutCubic(progress(minute, 1120, 1250));
                current.settle = 1 - (1 - progress(minute, 1250, 1300)) ** 3;

                const watch = watchRef.current;

                if (watch && current.closed > 0.97 && !current.shut) {
                    current.shut = true;
                    watch.classList.add('pk-shut');
                } else if (watch && current.closed < 0.9 && current.shut) {
                    current.shut = false;
                    watch.classList.remove('pk-shut');
                }

                paint();
            },
            [paint],
        ),
    );

    useEffect(() => {
        const stage = stageRef.current;

        if (reducedMotion || !stage) {
            swayRef.current = 0;
            pose.current.seconds = 0;
            secondHandRef.current?.style.removeProperty('transform');
            paint();

            return;
        }

        swayRef.current = 1;

        let frame = 0;
        let inView = false;

        const tick = (timestamp: number) => {
            const seconds = timestamp / 1000;

            pose.current.seconds = seconds;
            secondHandRef.current?.style.setProperty(
                'transform',
                `rotate(${(seconds % 60) * 6}deg)`,
            );
            paint();
            frame = requestAnimationFrame(tick);
        };

        const update = () => {
            const shouldRun = inView && document.visibilityState === 'visible';

            if (shouldRun && !frame) {
                frame = requestAnimationFrame(tick);
            } else if (!shouldRun && frame) {
                cancelAnimationFrame(frame);
                frame = 0;
            }
        };

        const observer = new IntersectionObserver((entries) => {
            inView = entries.some((entry) => entry.isIntersecting);
            update();
        });

        observer.observe(stage);
        document.addEventListener('visibilitychange', update);

        return () => {
            observer.disconnect();
            document.removeEventListener('visibilitychange', update);
            cancelAnimationFrame(frame);
        };
    }, [reducedMotion, paint]);

    return (
        <div ref={stageRef} className="landing-watch" aria-hidden>
            <div
                ref={watchRef}
                className="pk-watch"
                style={{
                    transform:
                        'translateX(30%) rotateX(10deg) rotateY(26deg) rotateZ(-14deg)',
                }}
            >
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
                        <div
                            ref={secondHandRef}
                            className="pk-hand pk-hand-second"
                        />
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
                    style={{ transform: 'translateZ(1px) rotateY(-135deg)' }}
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
    );
}
