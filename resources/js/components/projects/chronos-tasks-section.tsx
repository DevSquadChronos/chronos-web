import { useMemo } from 'react';
import { useTranslation } from 'react-i18next';
import ProjectTasksList from '@/components/projects/project-tasks-list';
import ProjectTasksSection from '@/components/projects/project-tasks-section';
import {
    filterChronosTasks,
    normalizeSearchQuery,
} from '@/lib/project-task-search';
import type { ProjectTask } from '@/types/tasks';

type Props = {
    readonly tasks: readonly ProjectTask[];
    readonly search: string;
    readonly canManageTasks: boolean;
    readonly onEdit: (task: ProjectTask) => void;
    readonly onDelete: (task: ProjectTask) => void;
};

export default function ChronosTasksSection({
    tasks,
    search,
    canManageTasks,
    onEdit,
    onDelete,
}: Props) {
    const { t } = useTranslation();
    const visibleTasks = useMemo(
        () => filterChronosTasks(tasks, search),
        [tasks, search],
    );
    const isSearching = normalizeSearchQuery(search) !== '';

    return (
        <ProjectTasksSection
            title={t('Chronos tasks')}
            count={visibleTasks.length}
        >
            <div className="max-h-72 min-w-0 overflow-x-hidden overflow-y-auto rounded-lg border border-dashed border-border bg-muted/40 p-1">
                <ProjectTasksList
                    tasks={visibleTasks}
                    emptyMessage={
                        isSearching
                            ? t('No Chronos tasks match your search.')
                            : t('No tasks yet.')
                    }
                    canManageTasks={canManageTasks}
                    onEdit={onEdit}
                    onDelete={onDelete}
                />
            </div>
        </ProjectTasksSection>
    );
}
