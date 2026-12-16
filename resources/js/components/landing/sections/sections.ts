/**
 * The page's sections as times of day. The pocket watch and the compact time bar read this to
 * name the section being read; each section shows its time above its heading.
 */
export type LandingSectionId =
    | 'hour'
    | 'seats'
    | 'team'
    | 'integrations'
    | 'trust'
    | 'source';

export const LANDING_SECTIONS: ReadonlyArray<{
    readonly id: LandingSectionId;
    readonly minute: number;
    readonly labelKey: string;
}> = [
    { id: 'hour', minute: 600, labelKey: 'One hour' },
    { id: 'seats', minute: 720, labelKey: 'Three seats' },
    { id: 'team', minute: 810, labelKey: 'The week' },
    { id: 'integrations', minute: 900, labelKey: 'Integrations' },
    { id: 'trust', minute: 990, labelKey: 'Proof' },
    { id: 'source', minute: 1080, labelKey: 'Your server' },
];

/** Label shown by the watch once the closing band is reached. */
export const EVENING_LABEL_KEY = 'Evening';

export function sectionOf(id: LandingSectionId) {
    return (
        LANDING_SECTIONS.find((section) => section.id === id) ??
        LANDING_SECTIONS[0]
    );
}
