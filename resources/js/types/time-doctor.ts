export type TimeDoctorImportStatus =
    | 'pending'
    | 'running'
    | 'completed'
    | 'completed_with_failures'
    | 'failed';

export type TimeDoctorImportPhase =
    | 'users'
    | 'projects'
    | 'tasks'
    | 'worklogs'
    | 'memberships';

export type TimeDoctorImportEntity =
    | 'user'
    | 'project'
    | 'task'
    | 'time_entry'
    | 'project_member';

export type TimeDoctorConnectionProps = {
    readonly companyName: string;
    readonly connectedAt: string | null;
    readonly connectedBy: string | null;
    readonly credentialsStored: boolean;
};

export type TimeDoctorImportSummaryRow = {
    readonly phase: TimeDoctorImportPhase;
    readonly created: number;
    readonly updated: number;
    readonly skipped: number;
    readonly failed: number;
};

export type TimeDoctorImportProps = {
    readonly id: number;
    readonly status: TimeDoctorImportStatus;
    readonly currentPhase: TimeDoctorImportPhase | null;
    readonly completedSteps: number;
    readonly totalSteps: number;
    readonly startDate: string | null;
    readonly startedAt: string | null;
    readonly finishedAt: string | null;
    readonly createdAt: string | null;
    readonly startedBy: string | null;
    readonly lastError: string | null;
    readonly summary: readonly TimeDoctorImportSummaryRow[];
    readonly notes: readonly string[];
};

export type TimeDoctorImportItemRow = {
    readonly id: number;
    readonly entity: TimeDoctorImportEntity;
    readonly outcome: 'skipped' | 'failed';
    readonly externalId: string | null;
    readonly reason: string;
    readonly name: string | null;
    readonly email: string | null;
    readonly startedAt: string | null;
    readonly projectName: string | null;
    readonly taskName: string | null;
    readonly startsOn: string | null;
    readonly endsOn: string | null;
};

export type TimeDoctorImportItemList = {
    readonly items: readonly TimeDoctorImportItemRow[];
    readonly total: number;
};

export type TimeDoctorImportItems = {
    readonly skipped: TimeDoctorImportItemList;
    readonly failed: TimeDoctorImportItemList;
};

export type TimeDoctorIntegrationPageProps = {
    readonly timeDoctor: TimeDoctorConnectionProps | null;
    readonly timeDoctorImport: TimeDoctorImportProps | null;
    readonly timeDoctorImportItems: TimeDoctorImportItems | null;
};
