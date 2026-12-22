import { useForm } from '@inertiajs/react';
import { useTranslation } from 'react-i18next';
import ConfirmDialog from '@/components/confirm-dialog';
import { archive as archiveProject } from '@/routes/projects';
import type { Project } from '@/types/projects';

type Props = {
    readonly open: boolean;
    readonly onOpenChange: (open: boolean) => void;
    readonly organization: { slug: string };
    readonly project: Project;
};

export default function ArchiveProjectDialog({
    open,
    onOpenChange,
    organization,
    project,
}: Props) {
    const { t } = useTranslation();
    const { submit, processing } = useForm();

    function archive() {
        submit(
            'post',
            archiveProject.url({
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
            title={t('Archive this project?')}
            description={t(
                '{{name}} moves to the archived tab and stops showing up where people pick a project. Members can no longer track time on it. Its tasks and time entries are kept, and you can restore it at any time.',
                {
                    name: project.name,
                },
            )}
            cancelLabel={t('Cancel')}
            confirmLabel={t('Archive project')}
            processing={processing}
            keepOpenOnConfirm
            onConfirm={archive}
        />
    );
}
