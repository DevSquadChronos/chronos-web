import { useTranslation } from 'react-i18next';
import ConfirmDialog from '@/components/confirm-dialog';
import { useDialogSubmit } from '@/hooks/use-dialog-submit';
import { destroy } from '@/routes/integrations/google-calendar';

type Props = {
    readonly open: boolean;
    readonly onOpenChange: (open: boolean) => void;
    readonly organization: { slug: string };
};

export default function DisconnectGoogleCalendarDialog({
    open,
    onOpenChange,
    organization,
}: Props) {
    const { t } = useTranslation();
    const { submit, processing } = useDialogSubmit(onOpenChange);

    function disconnect() {
        submit('delete', destroy.url({ organization: organization.slug }));
    }

    return (
        <ConfirmDialog
            open={open}
            onOpenChange={onOpenChange}
            title={t('Disconnect Google Calendar?')}
            description={t(
                'Your calendar events will no longer appear in the time tracker. Time you already tracked stays.',
            )}
            cancelLabel={t('Cancel')}
            confirmLabel={t('Disconnect')}
            variant="danger"
            processing={processing}
            keepOpenOnConfirm
            onConfirm={disconnect}
        />
    );
}
