export const PROJECT_COLORS = [
    'bg-dash-series-1',
    'bg-dash-success',
    'bg-[#8a6cc0]',
    'bg-[#b07cc6]',
    'bg-dash-worked',
];

export const OTHER_PROJECT_COLOR = 'bg-dash-border-strong';

export function colorForProjectRank(key: string, rank: number): string {
    if (key === 'other' || rank < 0) {
        return OTHER_PROJECT_COLOR;
    }

    return PROJECT_COLORS[rank % PROJECT_COLORS.length];
}

export const PROJECT_STROKE_COLORS = [
    'stroke-dash-series-1',
    'stroke-dash-success',
    'stroke-[#8a6cc0]',
    'stroke-[#b07cc6]',
    'stroke-dash-worked',
];

export const OTHER_PROJECT_STROKE_COLOR = 'stroke-dash-border-strong';

export function strokeColorForProjectRank(key: string, rank: number): string {
    if (key === 'other' || rank < 0) {
        return OTHER_PROJECT_STROKE_COLOR;
    }

    return PROJECT_STROKE_COLORS[rank % PROJECT_STROKE_COLORS.length];
}
