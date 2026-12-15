/**
 * Sample data shown in the landing page mock-ups. People, projects and task keys are
 * example data and are shown as written; only labels with a `labelKey` are translated.
 */

export type MockPerson = {
    id: string;
    name: string;
    initials: string;
    city: string;
    timeZone: string;
    /** Avatar colour slot, 1 to 5. */
    tone: 1 | 2 | 3 | 4 | 5;
};

export const PEOPLE: readonly MockPerson[] = [
    {
        id: 'ml',
        name: 'Marcos Lima',
        initials: 'ML',
        city: 'São Paulo',
        timeZone: 'America/Sao_Paulo',
        tone: 1,
    },
    {
        id: 'af',
        name: 'Ana Ferreira',
        initials: 'AF',
        city: 'Lisbon',
        timeZone: 'Europe/Lisbon',
        tone: 2,
    },
    {
        id: 'pn',
        name: 'Piotr Nowak',
        initials: 'PN',
        city: 'Kraków',
        timeZone: 'Europe/Warsaw',
        tone: 4,
    },
    {
        id: 'th',
        name: 'Tracy Hills',
        initials: 'TH',
        city: 'Austin',
        timeZone: 'America/Chicago',
        tone: 3,
    },
    {
        id: 'kt',
        name: 'Kei Tanaka',
        initials: 'KT',
        city: 'Tokyo',
        timeZone: 'Asia/Tokyo',
        tone: 5,
    },
];

export const ME = PEOPLE[0];

export type MockProject = { id: string; name: string; color: string };

export const PROJECTS: readonly MockProject[] = [
    { id: 'chronos', name: '[chronos] Redesign', color: '#5f2087' },
    { id: 'sparta', name: '[sparta] Store Page', color: '#0e9384' },
    { id: 'devsquad', name: 'DevSquad Internal', color: '#d97706' },
    { id: 'e3', name: '[e3] Landing Page', color: '#2563eb' },
];

export type MockTask = {
    id: string;
    title: string;
    jiraKey: string | null;
    projectId: string;
    pinned: boolean;
    /** Seconds already tracked today. */
    trackedToday: number;
};

export const TASKS: readonly MockTask[] = [
    {
        id: 't1',
        title: 'Fix timer drift on resume',
        jiraKey: 'CHRONOS-482',
        projectId: 'chronos',
        pinned: true,
        trackedToday: 6360,
    },
    {
        id: 't2',
        title: 'Sprint retro notes',
        jiraKey: 'OPS-118',
        projectId: 'devsquad',
        pinned: true,
        trackedToday: 4920,
    },
    {
        id: 't3',
        title: 'Retro action items',
        jiraKey: 'CHRONOS-477',
        projectId: 'chronos',
        pinned: false,
        trackedToday: 0,
    },
    {
        id: 't4',
        title: 'Store page v3, checkout',
        jiraKey: 'SPA-71',
        projectId: 'sparta',
        pinned: false,
        trackedToday: 2880,
    },
    {
        id: 't5',
        title: 'Hero copy review',
        jiraKey: null,
        projectId: 'e3',
        pinned: false,
        trackedToday: 1500,
    },
];

export function projectOf(task: MockTask): MockProject {
    return (
        PROJECTS.find((project) => project.id === task.projectId) ?? PROJECTS[0]
    );
}

/** Calendar event shown in the Jira and calendar chapter. Minutes of the day. */
export const CALENDAR_EVENT = {
    title: 'Design review sync',
    start: 700,
    end: 730,
    guests: 4,
    projectId: 'sparta',
} as const;

export type MockAppUsage = {
    id: string;
    name: string;
    seconds: number;
    meeting: boolean;
};

export const APP_USAGE: readonly MockAppUsage[] = [
    { id: 'vscode', name: 'Visual Studio Code', seconds: 9000, meeting: false },
    { id: 'figma', name: 'Figma', seconds: 4200, meeting: false },
    { id: 'zoom', name: 'Zoom', seconds: 2700, meeting: true },
    { id: 'chrome', name: 'Google Chrome', seconds: 2400, meeting: false },
    { id: 'meet', name: 'Google Meet', seconds: 1800, meeting: true },
];

/** Activity percent per 10-minute slot, 14:00 to 16:00. */
export const ACTIVITY_SLOTS: readonly number[] = [
    64, 78, 82, 70, 38, 12, 58, 86, 91, 80, 74, 69,
];

export type MockUtilization = { personId: string; percent: number };

/** Weekly utilisation against the expected weekly hours. */
export const UTILIZATION: readonly MockUtilization[] = [
    { personId: 'ml', percent: 86 },
    { personId: 'af', percent: 78 },
    { personId: 'pn', percent: 104 },
    { personId: 'th', percent: 64 },
    { personId: 'kt', percent: 72 },
];

export const UTILIZATION_TARGET = 80;

/** Weekly expected hours shown for the team. */
export const EXPECTED_WEEKLY_HOURS = 40;

/** A time off request moving from pending to approved. Dates are offsets in days from today. */
export const PTO_REQUEST = {
    personId: 'af',
    approverId: 'th',
    startOffsetDays: 9,
    days: 3,
} as const;

/** The alert that fires in the reports chapter. */
export const ALERT = {
    taskId: 't1',
    hoursLimit: 4,
} as const;

/** The MCP exchange in the AI assistants chapter. */
export const MCP_EXCHANGE = {
    taskKey: 'CHRONOS-482',
    tool: 'tracked-time-report',
    weekSeconds: 41_400,
    todaySeconds: 6360,
} as const;

export function personOf(id: string): MockPerson {
    return PEOPLE.find((person) => person.id === id) ?? ME;
}
