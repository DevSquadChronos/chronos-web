import { useTranslation } from 'react-i18next';
import ConfirmDialog from '@/components/confirm-dialog';

type Props = {
    readonly open: boolean;
    readonly onOpenChange: (open: boolean) => void;
    readonly processing: boolean;
    readonly onConfirm: () => void;
};

export default function NewMcpTokenDialog({
    open,
    onOpenChange,
    processing,
    onConfirm,
}: Props) {
    const { t } = useTranslation();

    return (
        <ConfirmDialog
            open={open}
            onOpenChange={onOpenChange}
            title={t('Create a new token?')}
            description={t(
                'The current token stops working right away. Paste the new one into every assistant that uses it.',
            )}
            cancelLabel={t('Cancel')}
            confirmLabel={t('Create new token')}
            processing={processing}
            keepOpenOnConfirm
            onConfirm={onConfirm}
        />
    );
}
