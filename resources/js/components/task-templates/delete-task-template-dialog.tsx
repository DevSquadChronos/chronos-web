import { router } from '@inertiajs/react';
import { useState } from 'react';
import { useTranslation } from 'react-i18next';
import ConfirmDialog from '@/components/confirm-dialog';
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
        <ConfirmDialog
            open={open}
            onOpenChange={handleOpenChange}
            title={t('Delete task template?')}
            description={t(
                'This deletes "{{name}}" permanently. Deleting a task template does not affect any real tasks.',
                {
                    name: taskTemplate.name,
                },
            )}
            cancelLabel={t('Cancel')}
            confirmLabel={t('Delete task template')}
            variant="danger"
            processing={processing}
            cancelDisabled={processing}
            onConfirm={confirmDelete}
        />
    );
}
