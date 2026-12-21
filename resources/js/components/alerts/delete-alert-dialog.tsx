import { useForm } from '@inertiajs/react';
import { useTranslation } from 'react-i18next';
import ConfirmDialog from '@/components/confirm-dialog';
import { destroy as destroyAlert } from '@/routes/alerts';
import type { AlertRow } from '@/types/alerts';

type Props = {
    readonly open: boolean;
    readonly onOpenChange: (open: boolean) => void;
    readonly organization: string;
    readonly alert: AlertRow;
};

export default function DeleteAlertDialog({
    open,
    onOpenChange,
    organization,
    alert,
}: Props) {
    const { t } = useTranslation();
    const { submit, processing } = useForm();

    function destroy() {
        submit('delete', destroyAlert.url({ organization, alert: alert.id }), {
            preserveScroll: true,
            only: ['alerts', 'counts'],
            onSuccess: () => onOpenChange(false),
        });
    }

    return (
        <ConfirmDialog
            open={open}
            onOpenChange={onOpenChange}
            title={t('Delete {{name}}?', { name: alert.name })}
            description={t(
                "People stop receiving it right away. This can't be undone.",
            )}
            cancelLabel={t('Cancel')}
            confirmLabel={t('Delete alert')}
            variant="danger"
            processing={processing}
            keepOpenOnConfirm
            onConfirm={destroy}
        />
    );
}
