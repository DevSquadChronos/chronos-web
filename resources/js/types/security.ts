import type { Paginator } from '@/types/pagination';

export type SecuritySeverity = 'high' | 'medium' | 'low';

export type SecurityStatus = 'open' | 'reviewed' | 'dismissed';

export type SecurityType = 'command' | 'device' | 'pattern';

export type SecurityPeriod =
    | 'last-7-days'
    | 'last-2-weeks'
    | 'this-month'
    | 'range';

export type SecuritySort = 'time' | 'severity' | 'type' | 'person' | 'status';

export type SecurityDetail = {
    label: string;
    value: string;
};

export type SecurityEventRow = {
    id: number;
    startedAt: string;
    severity: SecuritySeverity;
    type: SecurityType;
    title: string;
    person: { id: number; name: string; avatar: string | null };
    status: SecurityStatus;
    occurrences: number;
    lastOccurredAt: string;
    statusChangedBy: string | null;
    statusChangedAt: string | null;
    computer: string | null;
    details: SecurityDetail[];
    day: { member: number; date: string } | null;
    canChangeStatus: boolean;
};

export type SecurityFilters = {
    period: SecurityPeriod;
    start: string;
    end: string;
    type: SecurityType | null;
    person: number | null;
    status: SecurityStatus | null;
    search: string | null;
    sort: SecuritySort;
    direction: 'asc' | 'desc';
};

export type SecurityTypeCounts = {
    all: number;
    command: number;
    device: number;
    pattern: number;
};

export type SecuritySummary = {
    open: number;
    openHigh: number;
    lastEventAt: string | null;
};

export type SecurityPageProps = {
    events: Paginator<SecurityEventRow>;
    filters: SecurityFilters;
    typeCounts: SecurityTypeCounts;
    summary: SecuritySummary;
    people: { value: string; label: string }[];
    timezone: string;
};
