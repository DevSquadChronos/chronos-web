import {
    Bot,
    CalendarDays,
    GitBranch,
    KeyRound,
    MessageSquare,
    SquareKanban,
    Timer,
} from 'lucide-react';
import type { LucideIcon } from 'lucide-react';

export type IntegrationId =
    | 'jira'
    | 'google-calendar'
    | 'slack'
    | 'github'
    | 'external-api'
    | 'ai-assistants'
    | 'time-doctor';

export type Integration = {
    id: IntegrationId;
    nameKey: string;
    descriptionKey: string;
    icon: LucideIcon;
    comingSoon: boolean;
};

export const jira: Integration = {
    id: 'jira',
    nameKey: 'Jira',
    descriptionKey:
        'Bring in your Jira projects and link each one to the Chronos project it belongs to.',
    icon: SquareKanban,
    comingSoon: false,
};

export const externalApi: Integration = {
    id: 'external-api',
    nameKey: 'API access',
    descriptionKey:
        'Generate an API key so external systems can read worked hours and idle time, and add PTOs.',
    icon: KeyRound,
    comingSoon: false,
};

export const aiAssistants: Integration = {
    id: 'ai-assistants',
    nameKey: 'AI assistants (MCP)',
    descriptionKey:
        'Ask Claude, ChatGPT, Cursor or another MCP client about the time you can see in Chronos, or have it start, pause and edit your own time.',
    icon: Bot,
    comingSoon: false,
};

export const timeDoctor: Integration = {
    id: 'time-doctor',
    nameKey: 'Time Doctor',
    descriptionKey:
        'Import users, projects, tasks and time entries from your Time Doctor company.',
    icon: Timer,
    comingSoon: false,
};

export const integrations: readonly Integration[] = [
    jira,
    externalApi,
    aiAssistants,
    timeDoctor,
    {
        id: 'google-calendar',
        nameKey: 'Google Calendar',
        descriptionKey:
            'Show meetings next to tracked time and turn events into entries.',
        icon: CalendarDays,
        comingSoon: false,
    },
    {
        id: 'slack',
        nameKey: 'Slack',
        descriptionKey:
            'Send timesheet reminders and approval requests to your workspace.',
        icon: MessageSquare,
        comingSoon: true,
    },
    {
        id: 'github',
        nameKey: 'GitHub',
        descriptionKey:
            'Suggest tasks from pull requests and issues assigned to you.',
        icon: GitBranch,
        comingSoon: true,
    },
];

const dateFormat = new Intl.DateTimeFormat(undefined, { dateStyle: 'medium' });

export function formatIntegrationDate(date: string): string {
    return dateFormat.format(new Date(date));
}

export function formatLastUsed(lastUsedAt: string | null): string {
    if (lastUsedAt === null) {
        return 'never';
    }

    const minutes = Math.round(
        (new Date(lastUsedAt).getTime() - Date.now()) / 60_000,
    );
    const relative = new Intl.RelativeTimeFormat(undefined, {
        numeric: 'auto',
    });

    if (Math.abs(minutes) < 60) {
        return relative.format(minutes, 'minute');
    }

    if (Math.abs(minutes) < 60 * 24) {
        return relative.format(Math.round(minutes / 60), 'hour');
    }

    return relative.format(Math.round(minutes / (60 * 24)), 'day');
}
