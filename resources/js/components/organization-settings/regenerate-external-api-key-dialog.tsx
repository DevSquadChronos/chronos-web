import { router } from '@inertiajs/react';
import { useState } from 'react';
import { useTranslation } from 'react-i18next';
import ConfirmDialog from '@/components/confirm-dialog';
import { update } from '@/routes/integrations/external-api';

type Props = {
    readonly open: boolean;
    readonly onOpenChange: (open: boolean) => void;
    readonly organization: { readonly slug: string };
};

export default function RegenerateExternalApiKeyDialog({
    open,
    onOpenChange,
    organization,
}: Props) {
    const { t } = useTranslation();
    const [processing, setProcessing] = useState(false);

    function regenerate() {
        router.visit(update({ organization: organization.slug }), {
            preserveScroll: true,
            onStart: () => setProcessing(true),
            onFinish: () => setProcessing(false),
            onSuccess: () => onOpenChange(false),
        });
    }

    return (
        <ConfirmDialog
            open={open}
            onOpenChange={onOpenChange}
            title={t('Regenerate the API key?')}
            description={t(
                'The current key stops working immediately. Paste the new key into every system that uses it.',
            )}
            cancelLabel={t('Cancel')}
            confirmLabel={t('Regenerate key')}
            processing={processing}
            keepOpenOnConfirm
            onConfirm={regenerate}
        />
    );
}
