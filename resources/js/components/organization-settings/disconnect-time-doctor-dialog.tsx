import { useForm } from '@inertiajs/react';
import { useTranslation } from 'react-i18next';
import ConfirmDialog from '@/components/confirm-dialog';
import { destroy } from '@/routes/integrations/time-doctor';

type Props = {
    readonly open: boolean;
    readonly onOpenChange: (open: boolean) => void;
    readonly organization: { readonly slug: string };
    readonly importActive: boolean;
};

export default function DisconnectTimeDoctorDialog({
    open,
    onOpenChange,
    organization,
    importActive,
}: Props) {
    const { t } = useTranslation();
    const { submit, processing } = useForm();

    function disconnect() {
        submit('delete', destroy.url({ organization: organization.slug }), {
            preserveScroll: true,
            onSuccess: () => onOpenChange(false),
        });
    }

    return (
        <ConfirmDialog
            open={open}
            onOpenChange={onOpenChange}
            title={t('Disconnect Time Doctor?')}
            description={
                <>
                    {importActive &&
                        `${t('An import is running and will be cancelled.')} `}
                    {t(
                        'Stored Time Doctor credentials are removed. Users, projects, tasks and time entries already imported stay in Chronos. You can connect again at any time.',
                    )}
                </>
            }
            cancelLabel={t('Cancel')}
            confirmLabel={t('Disconnect')}
            variant="danger"
            processing={processing}
            keepOpenOnConfirm
            onConfirm={disconnect}
        />
    );
}
