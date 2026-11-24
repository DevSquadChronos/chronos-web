import { useTranslation } from 'react-i18next';
import TruncatedText from '@/components/truncated-text';
import type { TaskTemplateTask } from '@/types/task-templates';

type Props = {
    readonly tasks: TaskTemplateTask[];
};

export default function TaskTemplateTasksList({ tasks }: Props) {
    const { t } = useTranslation();

    if (tasks.length === 0) {
        return (
            <p className="text-sm text-muted-foreground">
                {t('taskTemplates.tasks.empty')}
            </p>
        );
    }

    return (
        <ul className="divide-y divide-border">
            {tasks.map((task) => (
                <li
                    key={task.id}
                    className="flex items-center gap-2 px-2 py-2.5"
                >
                    <div className="min-w-0 flex-1">
                        <TruncatedText
                            text={task.title}
                            className="truncate text-sm font-medium"
                        />
                        <TruncatedText
                            text={
                                task.description ??
                                t('taskTemplates.noDescription')
                            }
                            className="truncate text-sm text-muted-foreground"
                        />
                    </div>
                </li>
            ))}
        </ul>
    );
}
