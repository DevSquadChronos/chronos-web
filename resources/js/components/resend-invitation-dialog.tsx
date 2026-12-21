import { useTranslation } from 'react-i18next';
import ConfirmDialog from '@/components/confirm-dialog';

type Props = {
    readonly open: boolean;
    readonly onOpenChange: (open: boolean) => void;
    readonly email: string;
    readonly onConfirm: () => void;
};

export default function ResendInvitationDialog({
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
            title={t('Resend invitation?')}
            description={t(
                "This sends a new invitation email to {{email}} and resets the link's expiration.",
                {
                    email,
                },
            )}
            cancelLabel={t('Close')}
            confirmLabel={t('Resend invitation')}
            onConfirm={onConfirm}
        />
    );
}
