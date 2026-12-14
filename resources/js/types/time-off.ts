export type PtoRequestStatus = 'pending' | 'approved' | 'declined';

export type PtoRequestRow = {
    id: number;
    date: string;
    endDate: string;
    dayCount: number;
    expectedSeconds: number;
    /** A single day taken off for fewer than 8 hours. */
    partOfDay: boolean;
    status: PtoRequestStatus;
    /** Why an approver rejected it; only on the requester's own declined requests. */
    reason: string | null;
    requestedAt: string | null;
    canCancel: boolean;
};

export type BookedDay = {
    date: string;
    status: Extract<PtoRequestStatus, 'pending' | 'approved'>;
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
    /** The most days one request can cover. */
    maxPeriodDays: number;
    bookedDays: BookedDay[];
    /** Requests waiting on the viewer; null when they cannot approve. */
    approvalsCount: number | null;
    requests?: PtoRequestRow[];
};

export type PtoApprovalRow = {
    id: number;
    date: string;
    endDate: string;
    dayCount: number;
    expectedSeconds: number;
    /** A single day taken off for fewer than 8 hours. */
    partOfDay: boolean;
    status: PtoRequestStatus;
    requester: { id: number; name: string; avatar: string | null };
    approver: { id: number; name: string } | null;
    decidedAt: string | null;
    canApprove: boolean;
    canDecline: boolean;
};

export type TimeOffApprovalsPageProps = {
    timezone: string;
    approvalsCount: number;
    toApprove?: PtoApprovalRow[];
    approved?: PtoApprovalRow[];
};
