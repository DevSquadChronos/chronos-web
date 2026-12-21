import { useForm } from '@inertiajs/react';
import { useTranslation } from 'react-i18next';
import ConfirmDialog from '@/components/confirm-dialog';
import { destroy } from '@/routes/integrations/external-api';

type Props = {
    readonly open: boolean;
    readonly onOpenChange: (open: boolean) => void;
    readonly organization: { readonly slug: string };
};

export default function InvalidateExternalApiKeyDialog({
    open,
    onOpenChange,
    organization,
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
            title={t('Invalidate the API key?')}
            description={t(
                'Every system using this key loses access immediately and the key stops working. You can generate a new key at any time.',
            )}
            cancelLabel={t('Cancel')}
            confirmLabel={t('Invalidate')}
            variant="danger"
            processing={processing}
            keepOpenOnConfirm
            onConfirm={disconnect}
        />
    );
}
