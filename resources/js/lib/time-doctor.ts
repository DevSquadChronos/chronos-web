import type {
    TimeDoctorImportEntity,
    TimeDoctorImportPhase,
    TimeDoctorImportStatus,
} from '@/types/time-doctor';

export const phaseLabels: Record<TimeDoctorImportPhase, string> = {
    users: 'Users',
    projects: 'Projects',
    tasks: 'Tasks',
    worklogs: 'Time entries',
    memberships: 'Project memberships',
};

export const entityLabels: Record<TimeDoctorImportEntity, string> = {
    user: 'User',
    project: 'Project',
    task: 'Task',
    time_entry: 'Time entry',
    project_member: 'Project membership',
};

export const statusLabels: Record<TimeDoctorImportStatus, string> = {
    pending: 'Pending',
    running: 'Running',
    completed: 'Completed',
    completed_with_failures: 'Completed with failures',
    failed: 'Failed',
};

export const statusVariants: Record<
    TimeDoctorImportStatus,
    'neutral' | 'primary' | 'green' | 'amber' | 'red'
> = {
    pending: 'neutral',
    running: 'primary',
    completed: 'green',
    completed_with_failures: 'amber',
    failed: 'red',
};

export function isImportActive(status: TimeDoctorImportStatus): boolean {
    return status === 'pending' || status === 'running';
}
