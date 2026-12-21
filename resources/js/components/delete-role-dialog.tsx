import { useTranslation } from 'react-i18next';
import ConfirmDialog from '@/components/confirm-dialog';
import { useDialogSubmit } from '@/hooks/use-dialog-submit';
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
    const { submit, processing } = useDialogSubmit(onOpenChange);

    function destroy() {
        submit(
            'delete',
            destroyRole.url({
                organization: organization.slug,
                role: role.id,
            }),
        );
    }

    return (
        <ConfirmDialog
            open={open}
            onOpenChange={onOpenChange}
            title={t('Delete this role?')}
            description={t(
                '{{name}} will be removed. Members currently assigned to it move to the default Developer role.',
                {
                    name: role.label,
                },
            )}
            cancelLabel={t('Cancel')}
            confirmLabel={t('Delete role')}
            variant="danger"
            processing={processing}
            keepOpenOnConfirm
            onConfirm={destroy}
        />
    );
}
