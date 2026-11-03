import {
    CalendarDays,
    GitBranch,
    MessageSquare,
    SquareKanban,
    Wallet,
} from 'lucide-react';
import type { LucideIcon } from 'lucide-react';

export type IntegrationId =
    | 'jira'
    | 'google-calendar'
    | 'slack'
    | 'github'
    | 'sparta';

export type Integration = {
    id: IntegrationId;
    name: string;
    description: string;
    icon: LucideIcon;
    comingSoon: boolean;
};

export const jira: Integration = {
    id: 'jira',
    name: 'Jira',
    description:
        'Bring in your Jira projects and link each one to the Chronos project it belongs to.',
    icon: SquareKanban,
    comingSoon: false,
};

export const sparta: Integration = {
    id: 'sparta',
    name: 'Sparta',
    description:
        'Let Sparta read worked hours and idle time, and add PTOs, for payroll.',
    icon: Wallet,
    comingSoon: false,
};

export const integrations: readonly Integration[] = [
    jira,
    sparta,
    {
        id: 'google-calendar',
        name: 'Google Calendar',
        description:
            'Show meetings next to tracked time and turn events into entries.',
        icon: CalendarDays,
        comingSoon: true,
    },
    {
        id: 'slack',
        name: 'Slack',
        description:
            'Send timesheet reminders and approval requests to your workspace.',
        icon: MessageSquare,
        comingSoon: true,
    },
    {
        id: 'github',
        name: 'GitHub',
        description:
            'Suggest tasks from pull requests and issues assigned to you.',
        icon: GitBranch,
        comingSoon: true,
    },
];
