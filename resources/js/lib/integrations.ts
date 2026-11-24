import {
    CalendarDays,
    GitBranch,
    KeyRound,
    MessageSquare,
    SquareKanban,
} from 'lucide-react';
import type { LucideIcon } from 'lucide-react';

export type IntegrationId =
    | 'jira'
    | 'google-calendar'
    | 'slack'
    | 'github'
    | 'external-api';

export type Integration = {
    id: IntegrationId;
    nameKey: string;
    descriptionKey: string;
    icon: LucideIcon;
    comingSoon: boolean;
};

export const jira: Integration = {
    id: 'jira',
    nameKey: 'orgSettings.integrations.items.jira.name',
    descriptionKey: 'orgSettings.integrations.items.jira.description',
    icon: SquareKanban,
    comingSoon: false,
};

export const externalApi: Integration = {
    id: 'external-api',
    nameKey: 'orgSettings.integrations.items.externalApi.name',
    descriptionKey: 'orgSettings.integrations.items.externalApi.description',
    icon: KeyRound,
    comingSoon: false,
};

export const integrations: readonly Integration[] = [
    jira,
    externalApi,
    {
        id: 'google-calendar',
        nameKey: 'orgSettings.integrations.items.googleCalendar.name',
        descriptionKey:
            'orgSettings.integrations.items.googleCalendar.description',
        icon: CalendarDays,
        comingSoon: false,
    },
    {
        id: 'slack',
        nameKey: 'orgSettings.integrations.items.slack.name',
        descriptionKey: 'orgSettings.integrations.items.slack.description',
        icon: MessageSquare,
        comingSoon: true,
    },
    {
        id: 'github',
        nameKey: 'orgSettings.integrations.items.github.name',
        descriptionKey: 'orgSettings.integrations.items.github.description',
        icon: GitBranch,
        comingSoon: true,
    },
];
