import type { Paginator } from '@/types/pagination';

export type AlertStatusFilter = 'all' | 'active' | 'paused';

export type AlertTypeValue = 'hourly' | 'estimate' | 'idle';

export type AlertAudienceValue = 'everyone' | 'teams' | 'people';

export type AlertRecipientValue = 'member' | 'manager' | 'admin';

export type AlertRow = {
    id: number;
    name: string;
    type: AlertTypeValue;
    typeLabel: string;
    triggerSummary: string;
    projectsLabel: string;
    peopleLabel: string;
    reach: number;
    reachLabel: string;
    notifiesLabel: string;
    active: boolean;
};

export type AlertsFilters = {
    status: AlertStatusFilter;
    type: AlertTypeValue | null;
    search: string | null;
};

export type AlertCounts = {
    all: number;
    active: number;
    paused: number;
};

export type AlertTranslationLanguage = 'pt' | 'es';

export type AlertTranslations = Record<AlertTranslationLanguage, string>;

export type AlertDraft = {
    name: string;
    type: AlertTypeValue;
    every_hours: string;
    thresholds: number[];
    idle_percent: number;
    idle_after_hours: string;
    project_ids: number[];
    audience: AlertAudienceValue;
    role_ids: number[];
    member_ids: number[];
    recipients: AlertRecipientValue[];
    message: string;
    name_translations: AlertTranslations;
    message_translations: AlertTranslations;
};

export type AlertSummary = {
    triggerSummary: string;
    notifiesLabel: string;
    projectsLabel: string;
    peopleLabel: string;
    reach: number;
    reachLabel: string;
};

export type AlertEditor = {
    mode: 'create' | 'edit';
    alert: AlertDraft & { id: number | null };
    archivedProjects: AlertFormOption[];
    summary: AlertSummary;
};

export type AlertFormOption = {
    value: string;
    label: string;
};

export type AlertFormOptions = {
    types: {
        value: AlertTypeValue;
        label: string;
        description: string;
        defaultMessage: string;
        defaultMessages: AlertTranslations;
        variables: string[];
    }[];
    triggers: {
        everyHours: string[];
        thresholds: number[];
        idlePercents: number[];
        idleAfterHours: string[];
        qa: {
            everyHours: string[];
            thresholds: number[];
            idlePercents: number[];
            idleAfterHours: string[];
        };
    };
    projects: AlertFormOption[];
    roles: AlertFormOption[];
    members: AlertFormOption[];
    recipients: {
        value: AlertRecipientValue;
        label: string;
        description: string;
    }[];
};

export type AlertsPageProps = {
    alerts: Paginator<AlertRow>;
    filters: AlertsFilters;
    counts: AlertCounts;
    editor: AlertEditor | null;
    formOptions?: AlertFormOptions;
};
