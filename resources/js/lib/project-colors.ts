export const PROJECT_COLORS = [
    'bg-indigo-500',
    'bg-yellow-400',
    'bg-emerald-200 dark:bg-emerald-400',
    'bg-sky-400',
    'bg-rose-400',
];

export const OTHER_PROJECT_COLOR = 'bg-slate-400';

export function colorForProjectRank(key: string, rank: number): string {
    if (key === 'other' || rank < 0) {
        return OTHER_PROJECT_COLOR;
    }

    return PROJECT_COLORS[rank % PROJECT_COLORS.length];
}

export const PROJECT_STROKE_COLORS = [
    'stroke-indigo-500',
    'stroke-yellow-400',
    'stroke-emerald-200 dark:stroke-emerald-400',
    'stroke-sky-400',
    'stroke-rose-400',
];

export const OTHER_PROJECT_STROKE_COLOR = 'stroke-slate-400';

export function strokeColorForProjectRank(key: string, rank: number): string {
    if (key === 'other' || rank < 0) {
        return OTHER_PROJECT_STROKE_COLOR;
    }

    return PROJECT_STROKE_COLORS[rank % PROJECT_STROKE_COLORS.length];
}
