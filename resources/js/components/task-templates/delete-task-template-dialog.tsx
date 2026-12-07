import { router } from '@inertiajs/react';
import { useState } from 'react';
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
import { destroy } from '@/routes/task-templates';
import type { TaskTemplate } from '@/types/task-templates';

type Props = {
    readonly open: boolean;
    readonly onOpenChange: (open: boolean) => void;
    readonly organization: { slug: string };
    readonly taskTemplate: TaskTemplate;
    readonly onSuccess?: () => void;
};

export default function DeleteTaskTemplateDialog({
    open,
    onOpenChange,
    organization,
    taskTemplate,
    onSuccess,
}: Props) {
    const { t } = useTranslation();
    const [processing, setProcessing] = useState(false);

    function handleOpenChange(nextOpen: boolean) {
        if (!nextOpen && processing) {
            return;
        }

        onOpenChange(nextOpen);
    }

    function confirmDelete() {
        setProcessing(true);

        router.delete(
            destroy.url({
                organization: organization.slug,
                taskTemplate: taskTemplate.id,
            }),
            {
                preserveScroll: true,
                onSuccess: () => onSuccess?.(),
                onFinish: () => setProcessing(false),
            },
        );
    }

    return (
        <AlertDialog open={open} onOpenChange={handleOpenChange}>
            <AlertDialogContent>
                <AlertDialogHeader>
                    <AlertDialogTitle>
                        {t('Delete task template?')}
                    </AlertDialogTitle>
                    <AlertDialogDescription>
                        {t(
                            'This deletes "{{name}}" permanently. Deleting a task template does not affect any real tasks.',
                            {
                                name: taskTemplate.name,
                            },
                        )}
                    </AlertDialogDescription>
                </AlertDialogHeader>
                <AlertDialogFooter>
                    <AlertDialogCancel disabled={processing}>
                        {t('Cancel')}
                    </AlertDialogCancel>
                    <AlertDialogAction
                        variant="danger"
                        disabled={processing}
                        onClick={confirmDelete}
                    >
                        {processing && <Spinner />}
                        {t('Delete task template')}
                    </AlertDialogAction>
                </AlertDialogFooter>
            </AlertDialogContent>
        </AlertDialog>
    );
}
