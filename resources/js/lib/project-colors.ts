export const PROJECT_COLORS = [
    'bg-indigo-500',
    'bg-yellow-400',
    'bg-emerald-200 dark:bg-emerald-400',
    'bg-sky-400',
    'bg-rose-400',
];

export const OTHER_PROJECT_COLOR = 'bg-slate-300 dark:bg-slate-600';

export function colorForProjectRank(key: string, rank: number): string {
    if (key === 'other' || rank < 0) {
        return OTHER_PROJECT_COLOR;
    }

    return PROJECT_COLORS[rank % PROJECT_COLORS.length];
}
