import {
    CHECKOUT_TASK,
    MEETING_APP,
    REFUND_TASK,
    SPRINT_SYNC_MEETING,
    taskLabel,
} from '@/components/landing/demo-data';

/**
 * Sample data for the "One hour" ledger: 10:00 to 11:00 on a Tuesday, one entry per minute.
 * Activity levels come from a seeded generator so server and browser render the same bars.
 */
type MinuteKind = 'a' | 'b' | 'meet' | 'idle';

/** What a minute shows once the idle question is answered: idle minutes become `b` or `gone`. */
type ShownKind = MinuteKind | 'gone';

export type IdleAnswer = 'working' | 'not' | null;

type AppDetection =
    | { readonly type: 'apps'; readonly name: string }
    | { readonly type: 'meeting'; readonly name: string }
    | { readonly type: 'none' };

type LedgerMinute = {
    readonly minute: number;
    readonly kind: MinuteKind;
    readonly task: string;
    readonly app: AppDetection;
    readonly activity: number;
};

export type LaneBlock = {
    readonly from: number;
    readonly to: number;
    readonly tone: 'a' | 'b' | 'meet' | 'cal' | 'idle' | 'gone';
    readonly label: string | null;
    readonly labelKey: 'Idle' | 'Not working' | null;
};

export const HOUR_START_MINUTE = 600;
export const INITIAL_MINUTE = 34;
export const IDLE_FROM = 48;
const IDLE_TO = 55;
export const IDLE_ASK = 53;
export const IDLE_COUNT = IDLE_TO - IDLE_FROM + 1;
export const SCREENCAST_INTERVALS = [5, 10, 15] as const;
export type ScreencastInterval = (typeof SCREENCAST_INTERVALS)[number];

/** The minute the person started the timer again after answering "Not working". */
export const RESUME_MINUTE = IDLE_TO + 1;

const TASK_A = taskLabel(CHECKOUT_TASK);
const TASK_B = taskLabel(REFUND_TASK);
const TASK_B_KEY = REFUND_TASK.key;
const MEETING = SPRINT_SYNC_MEETING;

function seededRandom(seed: number): () => number {
    let state = seed;

    return () => {
        state = (state * 16807) % 2147483647;

        return state / 2147483647;
    };
}

function buildMinutes(): ReadonlyArray<LedgerMinute> {
    const random = seededRandom(7);

    return Array.from({ length: 60 }, (_, minute): LedgerMinute => {
        if (minute < 30) {
            return {
                minute,
                kind: 'a',
                task: TASK_A,
                app: { type: 'apps', name: 'VS Code, Terminal' },
                activity: 48 + Math.round(random() * 42),
            };
        }

        if (minute < 45) {
            return {
                minute,
                kind: 'meet',
                task: MEETING,
                app: { type: 'meeting', name: MEETING_APP },
                activity: 6 + Math.round(random() * 18),
            };
        }

        if (minute < IDLE_FROM || minute > IDLE_TO) {
            return {
                minute,
                kind: 'b',
                task: TASK_B,
                app: {
                    type: 'apps',
                    name: minute > IDLE_TO ? 'VS Code, Chrome' : 'VS Code',
                },
                activity: 40 + Math.round(random() * 45),
            };
        }

        return {
            minute,
            kind: 'idle',
            task: TASK_B,
            app: { type: 'none' },
            activity: 0,
        };
    });
}

export const LEDGER_MINUTES = buildMinutes();

export function shownKind(entry: LedgerMinute, answer: IdleAnswer): ShownKind {
    if (entry.kind !== 'idle') {
        return entry.kind;
    }

    if (answer === 'working') {
        return 'b';
    }

    return answer === 'not' ? 'gone' : 'idle';
}

/**
 * Minutes with a screencast: every `interval` minutes from 10:03. The timer ran through the idle
 * minutes, so their screencasts were taken whatever the answer to the idle question.
 */
export function screencastMinutes(interval: ScreencastInterval): number[] {
    const minutes: number[] = [];

    for (let minute = 3; minute < 60; minute += interval) {
        minutes.push(minute);
    }

    return minutes;
}

export function timerLane(answer: IdleAnswer): ReadonlyArray<LaneBlock> {
    const head: LaneBlock[] = [
        { from: 0, to: 29, tone: 'a', label: TASK_A, labelKey: null },
        { from: 30, to: 44, tone: 'meet', label: MEETING, labelKey: null },
    ];

    if (answer === 'working') {
        return [
            ...head,
            { from: 45, to: 59, tone: 'b', label: TASK_B, labelKey: null },
        ];
    }

    return [
        ...head,
        { from: 45, to: 47, tone: 'b', label: TASK_B_KEY, labelKey: null },
        answer === 'not'
            ? {
                  from: IDLE_FROM,
                  to: IDLE_TO,
                  tone: 'gone',
                  label: null,
                  labelKey: 'Not working',
              }
            : {
                  from: IDLE_FROM,
                  to: IDLE_TO,
                  tone: 'idle',
                  label: null,
                  labelKey: 'Idle',
              },
        {
            from: RESUME_MINUTE,
            to: 59,
            tone: 'b',
            label: TASK_B_KEY,
            labelKey: null,
        },
    ];
}

export const CALENDAR_LANE: ReadonlyArray<LaneBlock> = [
    { from: 30, to: 44, tone: 'cal', label: MEETING, labelKey: null },
];

export const APPS_LANE: ReadonlyArray<LaneBlock> = [
    { from: 30, to: 44, tone: 'meet', label: MEETING_APP, labelKey: null },
];
