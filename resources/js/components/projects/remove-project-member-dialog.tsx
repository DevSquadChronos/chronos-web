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
        <AlertDialog open={open} onOpenChange={onOpenChange}>
            <AlertDialogContent>
                <AlertDialogHeader>
                    <AlertDialogTitle>
                        {t('projects.removeMember.title')}
                    </AlertDialogTitle>
                    <AlertDialogDescription>
                        {t('projects.removeMember.description', {
                            name: member.name,
                        })}
                    </AlertDialogDescription>
                </AlertDialogHeader>
                <AlertDialogFooter>
                    <AlertDialogCancel>{t('common.cancel')}</AlertDialogCancel>
                    <AlertDialogAction
                        variant="danger"
                        disabled={processing}
                        onClick={(event) => {
                            event.preventDefault();
                            remove();
                        }}
                    >
                        {processing && <Spinner />}
                        {t('projects.removeMember.confirm')}
                    </AlertDialogAction>
                </AlertDialogFooter>
            </AlertDialogContent>
        </AlertDialog>
    );
}
