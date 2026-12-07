import { useForm } from '@inertiajs/react';
import { useTranslation } from 'react-i18next';
import {
    AlertDialog,
    AlertDialogAction,
    AlertDialogCancel,
    AlertDialogContent,
    AlertDialogDescription,
    AlertDialogFooter,
    AlertDialogHeader,
    AlertDialogTitle,
} from '@/components/ui/alert-dialog';
import { Spinner } from '@/components/ui/spinner';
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
    const { submit, processing } = useForm();

    function destroyTask() {
        submit(
            'delete',
            destroy.url({
                organization: organization.slug,
                project: project.id,
                task: task.id,
            }),
            {
                preserveScroll: true,
                onSuccess: () => onOpenChange(false),
            },
        );
    }

    return (
        <AlertDialog open={open} onOpenChange={onOpenChange}>
            <AlertDialogContent>
                <AlertDialogHeader>
                    <AlertDialogTitle>
                        {t('Delete this task?')}
                    </AlertDialogTitle>
                    <AlertDialogDescription>
                        {t(
                            '"{{title}}" will be permanently deleted. This cannot be undone.',
                            {
                                title: task.title,
                            },
                        )}
                    </AlertDialogDescription>
                </AlertDialogHeader>
                <AlertDialogFooter>
                    <AlertDialogCancel>{t('Cancel')}</AlertDialogCancel>
                    <AlertDialogAction
                        variant="danger"
                        disabled={processing}
                        onClick={(event) => {
                            event.preventDefault();
                            destroyTask();
                        }}
                    >
                        {processing && <Spinner />}
                        {t('Delete task')}
                    </AlertDialogAction>
                </AlertDialogFooter>
            </AlertDialogContent>
        </AlertDialog>
    );
}
