import { useTranslation } from 'react-i18next';
import ConfirmDialog from '@/components/confirm-dialog';

type Props = {
    readonly open: boolean;
    readonly onOpenChange: (open: boolean) => void;
    readonly name: string;
    readonly organizationName: string;
    readonly onConfirm: () => void;
};

export default function DeactivateMemberDialog({
    open,
    onOpenChange,
    name,
    organizationName,
    onConfirm,
}: Props) {
    const { t } = useTranslation();

    return (
        <ConfirmDialog
            open={open}
            onOpenChange={onOpenChange}
            title={t('Deactivate {{name}}?', { name })}
            description={t(
                '{{name}} loses access to {{organization}} straight away and stops appearing when people pick members. Their account and everything they worked on stay untouched, and you can reactivate them later.',
                {
                    name,
                    organization: organizationName,
                },
            )}
            cancelLabel={t('Close')}
            confirmLabel={t('Deactivate member')}
            variant="danger"
            onConfirm={onConfirm}
        />
    );
}
