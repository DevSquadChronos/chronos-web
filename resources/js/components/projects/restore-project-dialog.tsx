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
        <AlertDialog open={open} onOpenChange={onOpenChange}>
            <AlertDialogContent>
                <AlertDialogHeader>
                    <AlertDialogTitle>
                        {t('Restore this project?')}
                    </AlertDialogTitle>
                    <AlertDialogDescription>
                        {t(
                            '{{name}} moves back to the active tab and shows up again where people pick a project. Everyone who was on it keeps their access.',
                            {
                                name: project.name,
                            },
                        )}
                    </AlertDialogDescription>
                </AlertDialogHeader>
                <AlertDialogFooter>
                    <AlertDialogCancel>{t('Cancel')}</AlertDialogCancel>
                    <AlertDialogAction
                        disabled={processing}
                        onClick={(event) => {
                            event.preventDefault();
                            restore();
                        }}
                    >
                        {processing && <Spinner />}
                        {t('Restore project')}
                    </AlertDialogAction>
                </AlertDialogFooter>
            </AlertDialogContent>
        </AlertDialog>
    );
}
