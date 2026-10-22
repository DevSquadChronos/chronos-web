export const PROJECT_COLORS = [
    'bg-series-1',
    'bg-success',
    'bg-[#8a6cc0]',
    'bg-[#b07cc6]',
    'bg-timeline-worked',
];

export const OTHER_PROJECT_COLOR = 'bg-input';

export function colorForProjectRank(key: string, rank: number): string {
    if (key === 'other' || rank < 0) {
        return OTHER_PROJECT_COLOR;
    }

    return PROJECT_COLORS[rank % PROJECT_COLORS.length];
}

export const PROJECT_STROKE_COLORS = [
    'stroke-series-1',
    'stroke-success',
    'stroke-[#8a6cc0]',
    'stroke-[#b07cc6]',
    'stroke-timeline-worked',
];

export const OTHER_PROJECT_STROKE_COLOR = 'stroke-input';

export function strokeColorForProjectRank(key: string, rank: number): string {
    if (key === 'other' || rank < 0) {
        return OTHER_PROJECT_STROKE_COLOR;
    }

    return PROJECT_STROKE_COLORS[rank % PROJECT_STROKE_COLORS.length];
}
