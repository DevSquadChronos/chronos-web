export type PtoRequestStatus = 'pending' | 'approved' | 'declined';

export type PtoRequestRow = {
    id: number;
    date: string;
    endDate: string;
    dayCount: number;
    expectedSeconds: number;
    status: PtoRequestStatus;
    canCancel: boolean;
};

export type TimeOffBalances = {
    allowanceSeconds: number;
    /** Available seconds by calendar year, this year and the next. */
    available: Record<string, number>;
};

export type TimeOffPageProps = {
    timezone: string;
    balances: TimeOffBalances | null;
    expectedDaySeconds: number;
    requests: PtoRequestRow[];
};

export type PtoApprovalRow = {
    id: number;
    date: string;
    endDate: string;
    dayCount: number;
    expectedSeconds: number;
    status: PtoRequestStatus;
    requester: { id: number; name: string };
    canApprove: boolean;
    canDecline: boolean;
};

export type UpcomingTimeOffRow = {
    id: number;
    date: string;
    seconds: number;
    person: { id: number; name: string };
};

export type TimeOffApprovalsPageProps = {
    timezone: string;
    pending: PtoApprovalRow[];
    upcoming: UpcomingTimeOffRow[];
    declined: PtoApprovalRow[];
};
