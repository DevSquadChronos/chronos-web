import { useForm } from '@inertiajs/react';
import { useTranslation } from 'react-i18next';
import ConfirmDialog from '@/components/confirm-dialog';
import { restore as restoreProject } from '@/routes/projects';
import type { Project } from '@/types/projects';

type Props = {
    readonly open: boolean;
    readonly onOpenChange: (open: boolean) => void;
    readonly organization: { slug: string };
    readonly project: Project;
};

export default function RestoreProjectDialog({
    open,
    onOpenChange,
    organization,
    project,
}: Props) {
    const { t } = useTranslation();
    const { submit, processing } = useForm();

    function restore() {
        submit(
            'post',
            restoreProject.url({
                organization: organization.slug,
                project: project.id,
            }),
            {
                preserveScroll: true,
                onSuccess: () => onOpenChange(false),
            },
        );
    }

    return (
        <ConfirmDialog
            open={open}
            onOpenChange={onOpenChange}
            title={t('Restore this project?')}
            description={t(
                '{{name}} moves back to the active tab and shows up again where people pick a project. Everyone who was on it keeps their access.',
                {
                    name: project.name,
                },
            )}
            cancelLabel={t('Cancel')}
            confirmLabel={t('Restore project')}
            processing={processing}
            keepOpenOnConfirm
            onConfirm={restore}
        />
    );
}
