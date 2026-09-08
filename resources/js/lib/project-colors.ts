export const PROJECT_COLORS = [
    'bg-indigo-500',
    'bg-yellow-400',
    'bg-emerald-200 dark:bg-emerald-400',
    'bg-sky-400',
    'bg-rose-400',
];

// slate-400 in both modes: sits between the light track (slate-200) and the
// dark track (slate-600), so the "Other" bar stays visible against either.
export const OTHER_PROJECT_COLOR = 'bg-slate-400';

export function colorForProjectRank(key: string, rank: number): string {
    if (key === 'other' || rank < 0) {
        return OTHER_PROJECT_COLOR;
    }

    return PROJECT_COLORS[rank % PROJECT_COLORS.length];
}
