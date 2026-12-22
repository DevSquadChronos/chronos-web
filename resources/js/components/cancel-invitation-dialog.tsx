import { useTranslation } from 'react-i18next';
import ConfirmDialog from '@/components/confirm-dialog';

type Props = {
    readonly open: boolean;
    readonly onOpenChange: (open: boolean) => void;
    readonly email: string;
    readonly onConfirm: () => void;
};

export default function CancelInvitationDialog({
    open,
    onOpenChange,
    email,
    onConfirm,
}: Props) {
    const { t } = useTranslation();

    return (
        <ConfirmDialog
            open={open}
            onOpenChange={onOpenChange}
            title={t('Cancel invitation?')}
            description={t(
                'This cancels the invitation sent to {{email}}. Their invite link will stop working.',
                {
                    email,
                },
            )}
            cancelLabel={t('Close')}
            confirmLabel={t('Cancel invitation')}
            variant="danger"
            onConfirm={onConfirm}
        />
    );
}
