export type TimeDoctorImportState =
    | 'running'
    | 'finished'
    | 'finished_with_failures';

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
    readonly entity: TimeDoctorImportEntity;
    readonly created: number;
    readonly updated: number;
    readonly skipped: number;
    readonly failed: number;
};

export type TimeDoctorImportRecord = {
    readonly entity: TimeDoctorImportEntity;
    readonly externalId: string;
    readonly reason: string;
    readonly name?: string;
    readonly email?: string;
    readonly startedAt?: string;
    readonly projectName?: string | null;
    readonly taskName?: string | null;
    readonly startsOn?: string;
    readonly endsOn?: string;
};

export type TimeDoctorImportRecordList = {
    readonly items: readonly TimeDoctorImportRecord[];
    readonly total: number;
};

export type TimeDoctorImportProps = {
    readonly state: TimeDoctorImportState;
    readonly phase: TimeDoctorImportEntity | null;
    readonly progress: number;
    readonly processedJobs: number;
    readonly totalJobs: number;
    readonly failedJobs: number;
    readonly startDate: string | null;
    readonly startedBy: string | null;
    readonly startedAt: string | null;
    readonly finishedAt: string | null;
    readonly summary: readonly TimeDoctorImportSummaryRow[];
    readonly skipped: TimeDoctorImportRecordList;
    readonly failed: TimeDoctorImportRecordList;
    readonly notes: readonly string[];
};

/** What the Reverb progress event carries: the numbers that change while an import runs. */
export type TimeDoctorImportLiveProgress = Pick<
    TimeDoctorImportProps,
    | 'state'
    | 'phase'
    | 'progress'
    | 'processedJobs'
    | 'totalJobs'
    | 'failedJobs'
    | 'summary'
>;

export type TimeDoctorIntegrationPageProps = {
    readonly timeDoctor: TimeDoctorConnectionProps | null;
    readonly timeDoctorImport: TimeDoctorImportProps | null;
};
