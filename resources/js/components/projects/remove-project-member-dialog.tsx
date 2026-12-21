import { useForm } from '@inertiajs/react';
import { useTranslation } from 'react-i18next';
import ConfirmDialog from '@/components/confirm-dialog';
import { destroy } from '@/routes/projects/members';
import type { ProjectMember } from '@/types/projects';

type Props = {
    readonly open: boolean;
    readonly onOpenChange: (open: boolean) => void;
    readonly organization: { slug: string };
    readonly project: { id: number };
    readonly member: ProjectMember;
};

export default function RemoveProjectMemberDialog({
    open,
    onOpenChange,
    organization,
    project,
    member,
}: Props) {
    const { t } = useTranslation();
    const { submit, processing } = useForm();

    function remove() {
        submit(
            'delete',
            destroy.url({
                organization: organization.slug,
                project: project.id,
                user: member.id,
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
            title={t('Remove this member?')}
            description={t(
                '{{name}} loses access to log time and work on this project. Their past time entries are kept, and they can be added back at any time.',
                {
                    name: member.name,
                },
            )}
            cancelLabel={t('Cancel')}
            confirmLabel={t('Remove member')}
            variant="danger"
            processing={processing}
            keepOpenOnConfirm
            onConfirm={remove}
        />
    );
}
