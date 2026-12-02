import type {
    TimeDoctorImportEntity,
    TimeDoctorImportState,
} from '@/types/time-doctor';

export const entityLabels: Record<TimeDoctorImportEntity, string> = {
    user: 'Users',
    project: 'Projects',
    task: 'Tasks',
    time_entry: 'Time entries',
    project_member: 'Project memberships',
};

export const stateLabels: Record<TimeDoctorImportState, string> = {
    running: 'Running',
    finished: 'Finished',
    finished_with_failures: 'Finished with failures',
};

export const stateVariants: Record<
    TimeDoctorImportState,
    'primary' | 'green' | 'amber'
> = {
    running: 'primary',
    finished: 'green',
    finished_with_failures: 'amber',
};
