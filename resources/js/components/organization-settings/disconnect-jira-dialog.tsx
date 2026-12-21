import { useTranslation } from 'react-i18next';
import ConfirmDialog from '@/components/confirm-dialog';
import { useDialogSubmit } from '@/hooks/use-dialog-submit';
import { destroy } from '@/routes/integrations/jira';

type Props = {
    readonly open: boolean;
    readonly onOpenChange: (open: boolean) => void;
    readonly organization: { slug: string };
    readonly site: string;
};

export default function DisconnectJiraDialog({
    open,
    onOpenChange,
    organization,
    site,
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
            title={t('Disconnect Jira?')}
            description={t(
                'Chronos stops syncing projects from {{site}}. You can connect again at any time.',
                { site },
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
