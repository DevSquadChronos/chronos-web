import { useTranslation } from 'react-i18next';
import ConfirmDialog from '@/components/confirm-dialog';
import { useDialogSubmit } from '@/hooks/use-dialog-submit';
import { destroy } from '@/routes/projects/tasks';
import type { ProjectTask } from '@/types/tasks';

type Props = {
    readonly open: boolean;
    readonly onOpenChange: (open: boolean) => void;
    readonly organization: { slug: string };
    readonly project: { id: number };
    readonly task: ProjectTask;
};

export default function DeleteTaskDialog({
    open,
    onOpenChange,
    organization,
    project,
    task,
}: Props) {
    const { t } = useTranslation();
    const { submit, processing } = useDialogSubmit(onOpenChange);

    function destroyTask() {
        submit(
            'delete',
            destroy.url({
                organization: organization.slug,
                project: project.id,
                task: task.id,
            }),
        );
    }

    return (
        <ConfirmDialog
            open={open}
            onOpenChange={onOpenChange}
            title={t('Delete this task?')}
            description={t(
                '"{{title}}" will be permanently deleted. This cannot be undone.',
                {
                    title: task.title,
                },
            )}
            cancelLabel={t('Cancel')}
            confirmLabel={t('Delete task')}
            variant="danger"
            processing={processing}
            keepOpenOnConfirm
            onConfirm={destroyTask}
        />
    );
}
