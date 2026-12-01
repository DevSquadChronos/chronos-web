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
                        {t('Delete this role?')}
                    </AlertDialogTitle>
                    <AlertDialogDescription>
                        {t(
                            '{{name}} will be removed. Members currently assigned to it move to the default Developer role.',
                            {
                                name: role.label,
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
                            destroy();
                        }}
                    >
                        {processing && <Spinner />}
                        {t('Delete role')}{' '}
                    </AlertDialogAction>
                </AlertDialogFooter>
            </AlertDialogContent>
        </AlertDialog>
    );
}
