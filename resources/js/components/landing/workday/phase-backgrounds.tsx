import { Pause, Play } from 'lucide-react';
import { useCallback, useEffect, useRef, useState } from 'react';
import { useTranslation } from 'react-i18next';
import {
    DAY_END_MINUTE,
    DAY_START_MINUTE,
    useWorkdayFrame,
    useWorkdayPhase,
} from '@/components/landing/workday/workday-context';
import { useReducedMotion } from '@/hooks/use-reduced-motion';
import landscapePhoto from '@/images/landing/phase-landscape.webp';
import middayPhoto from '@/images/landing/phase-midday.webp';
import morningPhoto from '@/images/landing/phase-morning.webp';
import nightPhoto from '@/images/landing/phase-night.webp';
import type { WorkdayPhase } from '@/types/landing';

type PhotoLayer = {
    id: string;
    src: string;
    /** Minute at which this photo is fully shown. */
    anchor: number;
    filter: string;
    position: string;
};

const LAYERS: ReadonlyArray<PhotoLayer> = [
    {
        id: 'morning',
        src: morningPhoto,
        anchor: 450,
        filter: 'none',
        position: 'center 40%',
    },
    {
        id: 'midday',
        src: middayPhoto,
        anchor: 720,
        filter: 'brightness(1.08) saturate(0.85)',
        position: 'center 40%',
    },
    {
        id: 'landscape',
        src: landscapePhoto,
        anchor: 1020,
        filter: 'none',
        position: 'center 60%',
    },
    {
        id: 'night',
        src: nightPhoto,
        anchor: 1290,
        filter: 'brightness(0.7) saturate(1.1)',
        position: 'center 40%',
    },
];

const PHASE_LAYER: Readonly<Record<WorkdayPhase, number>> = {
    morning: 0,
    midday: 1,
    afternoon: 2,
    night: 3,
};

/** Index of the photo shown underneath and how far (0..1, smoothstep) the next one has faded in. */
function crossfadeAt(minute: number): { base: number; blend: number } {
    let base = 0;

    while (base < LAYERS.length - 2 && minute > LAYERS[base + 1].anchor) {
        base++;
    }

    const from = LAYERS[base].anchor;
    const to = LAYERS[base + 1].anchor;
    const linear = Math.min(1, Math.max(0, (minute - from) / (to - from)));

    return { base, blend: linear * linear * (3 - 2 * linear) };
}

/**
 * The fixed photo layer behind the page: morning, midday, landscape and night photos crossfade
 * as the workday minute advances, under a violet wash. A photo is only requested once the day
 * reaches the photo before it. Visitors can freeze the crossfade; with reduced motion the photo
 * follows the phase without fading and the control is hidden.
 */
export default function PhaseBackgrounds() {
    const { t } = useTranslation();
    const reducedMotion = useReducedMotion();
    const phase = useWorkdayPhase();
    const layerRefs = useRef<Array<HTMLImageElement | null>>([]);
    const lastMinute = useRef(DAY_START_MINUTE);
    const [paused, setPaused] = useState(false);
    const [loadedUpTo, setLoadedUpTo] = useState(0);
    const [inDay, setInDay] = useState(false);
    const inDayRef = useRef(false);
    const loadedUpToRef = useRef(0);

    const paint = useCallback((minute: number) => {
        const { base, blend } = crossfadeAt(minute);

        layerRefs.current.forEach((layer, index) => {
            if (!layer) {
                return;
            }

            let opacity = 0;

            if (index === base) {
                opacity = 1;
            } else if (index === base + 1) {
                opacity = blend;
            }

            layer.style.opacity = opacity.toFixed(3);
        });
    }, []);

    const animated = !reducedMotion && !paused;

    useWorkdayFrame(
        useCallback(
            (minute: number) => {
                lastMinute.current = minute;

                const isInDay =
                    minute > DAY_START_MINUTE && minute < DAY_END_MINUTE;

                if (isInDay !== inDayRef.current) {
                    inDayRef.current = isInDay;
                    setInDay(isInDay);
                }

                const needed = crossfadeAt(minute).base + 1;

                if (
                    minute > DAY_START_MINUTE &&
                    needed > loadedUpToRef.current
                ) {
                    loadedUpToRef.current = needed;
                    setLoadedUpTo(needed);
                }

                if (animated) {
                    paint(minute);
                }
            },
            [animated, paint],
        ),
    );

    useEffect(() => {
        if (animated) {
            paint(lastMinute.current);
        }
    }, [animated, paint]);

    useEffect(() => {
        if (!reducedMotion) {
            return;
        }

        layerRefs.current.forEach((layer, index) => {
            if (layer) {
                layer.style.opacity = index === PHASE_LAYER[phase] ? '1' : '0';
            }
        });
    }, [reducedMotion, phase]);

    return (
        <>
            <div
                aria-hidden
                className="pointer-events-none fixed inset-0 -z-10 overflow-hidden bg-oxford"
            >
                {LAYERS.map((layer, index) => {
                    const shouldLoad =
                        index <= loadedUpTo ||
                        (reducedMotion && index === PHASE_LAYER[phase]);

                    return (
                        <img
                            key={layer.id}
                            ref={(element) => {
                                layerRefs.current[index] = element;
                            }}
                            src={shouldLoad ? layer.src : undefined}
                            alt=""
                            decoding="async"
                            loading={index === 0 ? 'eager' : 'lazy'}
                            fetchPriority={index === 0 ? 'low' : undefined}
                            className="absolute inset-0 size-full object-cover will-change-[opacity]"
                            style={{
                                objectPosition: layer.position,
                                filter: layer.filter,
                                opacity: index === 0 ? 1 : 0,
                            }}
                        />
                    );
                })}
                <div className="absolute inset-0 bg-[linear-gradient(180deg,rgba(42,11,110,.45),rgba(11,15,34,.55))] mix-blend-multiply" />
            </div>
            {!reducedMotion && (inDay || paused) && (
                <button
                    type="button"
                    onClick={() => setPaused((value) => !value)}
                    className="fixed bottom-4 left-4 z-40 inline-flex items-center gap-1.5 rounded-full bg-[rgba(11,15,34,.62)] p-2 text-xs font-semibold text-white/80 shadow-[0_0_0_1px_rgba(212,196,234,.18)] backdrop-blur-md transition-colors hover:text-white focus-visible:ring-2 focus-visible:ring-electric focus-visible:outline-none sm:px-3 sm:py-1.5"
                >
                    {paused ? (
                        <Play aria-hidden className="size-3.5" />
                    ) : (
                        <Pause aria-hidden className="size-3.5" />
                    )}
                    <span className="sr-only sm:not-sr-only">
                        {paused ? t('Play background') : t('Pause background')}
                    </span>
                </button>
            )}
        </>
    );
}
