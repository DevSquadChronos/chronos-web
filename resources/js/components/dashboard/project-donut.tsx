import { useEffect, useState } from 'react';
import TruncatedText from '@/components/truncated-text';
import { formatPercent } from '@/lib/dashboard';
import { useFormat } from '@/lib/format';
import {
    colorForProjectRank,
    strokeColorForProjectRank,
} from '@/lib/project-colors';
import { cn } from '@/lib/utils';
import type { DashboardProjectSlice } from '@/types/dashboard';

const SIZE = 156;
const THICKNESS = 22;
const HOVER_THICKNESS = THICKNESS + 4;
const SEGMENT_GAP = 2;
const RADIUS = (SIZE - THICKNESS) / 2;
const CIRCUMFERENCE = 2 * Math.PI * RADIUS;
const DRAW_IN_MS = 320;

type Props = {
    readonly slices: readonly DashboardProjectSlice[];
    readonly totalSeconds: number;
    readonly centerLabel?: string;
};

function prefersReducedMotion(): boolean {
    return (
        globalThis.window?.matchMedia('(prefers-reduced-motion: reduce)')
            .matches ?? false
    );
}

function useDrawIn(replayKey: string): number {
    const [progress, setProgress] = useState(() =>
        prefersReducedMotion() ? 1 : 0,
    );

    useEffect(() => {
        if (prefersReducedMotion()) {
            return undefined;
        }

        let frame = 0;
        let startedAt: number | null = null;

        const tick = (now: number) => {
            startedAt ??= now;
            const elapsed = Math.min(1, (now - startedAt) / DRAW_IN_MS);

            setProgress(1 - Math.pow(1 - elapsed, 3));

            if (elapsed < 1) {
                frame = requestAnimationFrame(tick);
            }
        };

        frame = requestAnimationFrame(tick);

        return () => cancelAnimationFrame(frame);
    }, [replayKey]);

    return progress;
}

export default function ProjectDonut({
    slices,
    totalSeconds,
    centerLabel,
}: Props) {
    const { duration } = useFormat();
    const [hovered, setHovered] = useState<string | null>(null);
    const progress = useDrawIn(slices.map((slice) => slice.key).join(','));

    const focused = slices.find((slice) => slice.key === hovered) ?? slices[0];
    const dims = (slice: DashboardProjectSlice) =>
        hovered !== null && hovered !== slice.key;

    const segments = slices.reduce<
        { slice: DashboardProjectSlice; length: number; offset: number }[]
    >((built, slice) => {
        const previous = built.at(-1);
        const offset =
            previous === undefined ? 0 : previous.offset + previous.length;
        const length =
            totalSeconds > 0
                ? (slice.seconds / totalSeconds) * CIRCUMFERENCE * progress
                : 0;

        return [...built, { slice, length, offset }];
    }, []);

    return (
        <div className="flex flex-wrap items-center gap-6">
            <div className="relative size-39 shrink-0">
                <svg
                    viewBox={`0 0 ${SIZE} ${SIZE}`}
                    className="size-full -rotate-90 overflow-visible"
                    role="img"
                    aria-label={`${formatPercent(focused.seconds, totalSeconds)} ${focused.label}`}
                    onMouseLeave={() => setHovered(null)}
                >
                    <circle
                        cx={SIZE / 2}
                        cy={SIZE / 2}
                        r={RADIUS}
                        fill="none"
                        strokeWidth={THICKNESS}
                        className="stroke-muted"
                    />

                    {segments.map(({ slice, length, offset }, rank) => {
                        const gap =
                            segments.length > 1
                                ? Math.min(SEGMENT_GAP, length)
                                : 0;

                        return (
                            <circle
                                key={slice.key}
                                cx={SIZE / 2}
                                cy={SIZE / 2}
                                r={RADIUS}
                                fill="none"
                                strokeWidth={
                                    hovered === slice.key
                                        ? HOVER_THICKNESS
                                        : THICKNESS
                                }
                                strokeDasharray={`${Math.max(0, length - gap)} ${CIRCUMFERENCE}`}
                                strokeDashoffset={-offset}
                                className={cn(
                                    'transition-[opacity,stroke-width] duration-150',
                                    strokeColorForProjectRank(slice.key, rank),
                                    dims(slice) && 'opacity-30',
                                )}
                                onMouseEnter={() => setHovered(slice.key)}
                            />
                        );
                    })}
                </svg>

                <div className="pointer-events-none absolute inset-0 flex flex-col items-center justify-center px-6 text-center">
                    {centerLabel !== undefined && hovered === null ? (
                        <>
                            <p className="max-w-full truncate text-[13px]/[18px] font-medium text-muted-foreground">
                                {centerLabel}
                            </p>
                            <p className="font-sans text-xl font-extrabold text-foreground tabular-nums">
                                {duration(totalSeconds)}
                            </p>
                        </>
                    ) : (
                        <>
                            <p className="font-sans text-3xl/9 font-extrabold text-foreground tabular-nums">
                                {formatPercent(focused.seconds, totalSeconds)}
                            </p>
                            <p className="max-w-full truncate text-[13px]/[18px] font-medium text-muted-foreground">
                                {focused.label}
                            </p>
                        </>
                    )}
                </div>
            </div>

            <ul className="flex min-w-40 flex-1 flex-col gap-2">
                {slices.map((slice, rank) => (
                    <li key={slice.key}>
                        <button
                            type="button"
                            onMouseEnter={() => setHovered(slice.key)}
                            onMouseLeave={() => setHovered(null)}
                            onFocus={() => setHovered(slice.key)}
                            onBlur={() => setHovered(null)}
                            className={cn(
                                'grid w-full cursor-default grid-cols-[10px_minmax(0,1fr)_auto] items-center gap-2 rounded-sm text-left text-sm font-medium text-body transition-opacity focus-visible:ring-2 focus-visible:ring-ring focus-visible:outline-none',
                                dims(slice) && 'opacity-50',
                            )}
                        >
                            <span
                                className={cn(
                                    'size-2.5 rounded-[2px]',
                                    colorForProjectRank(slice.key, rank),
                                )}
                            />
                            <TruncatedText text={slice.label} />
                            <span className="font-semibold text-foreground tabular-nums">
                                {duration(slice.seconds)}
                            </span>
                        </button>
                    </li>
                ))}
            </ul>
        </div>
    );
}
