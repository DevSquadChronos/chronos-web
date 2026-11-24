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
import { destroy as destroyRole } from '@/routes/roles';

type Role = {
    id: number;
    label: string;
};

type Props = {
    readonly open: boolean;
    readonly onOpenChange: (open: boolean) => void;
    readonly organization: { slug: string };
    readonly role: Role;
};

export default function DeleteRoleDialog({
    open,
    onOpenChange,
    organization,
    role,
}: Props) {
    const { t } = useTranslation();
    const { submit, processing } = useForm();

    function destroy() {
        submit(
            'delete',
            destroyRole.url({
                organization: organization.slug,
                role: role.id,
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
                        {t('roles.deleteDialog.title')}
                    </AlertDialogTitle>
                    <AlertDialogDescription>
                        {t('roles.deleteDialog.description', {
                            name: role.label,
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
                            destroy();
                        }}
                    >
                        {processing && <Spinner />}
                        {t('roles.deleteDialog.confirm')}{' '}
                    </AlertDialogAction>
                </AlertDialogFooter>
            </AlertDialogContent>
        </AlertDialog>
    );
}
