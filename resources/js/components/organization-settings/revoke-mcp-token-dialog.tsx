import { useForm } from '@inertiajs/react';
import { useTranslation } from 'react-i18next';
import ConfirmDialog from '@/components/confirm-dialog';
import { destroy } from '@/routes/integrations/mcp';

type Props = {
    readonly open: boolean;
    readonly onOpenChange: (open: boolean) => void;
    readonly organization: { readonly slug: string };
};

export default function RevokeMcpTokenDialog({
    open,
    onOpenChange,
    organization,
}: Props) {
    const { t } = useTranslation();
    const { submit, processing } = useForm();

    function revoke() {
        submit('delete', destroy.url({ organization: organization.slug }), {
            preserveScroll: true,
            onSuccess: () => onOpenChange(false),
        });
    }

    return (
        <ConfirmDialog
            open={open}
            onOpenChange={onOpenChange}
            title={t('Revoke the token?')}
            description={t(
                'Every assistant using it loses access to Chronos right away. You can create a new one at any time.',
            )}
            cancelLabel={t('Cancel')}
            confirmLabel={t('Revoke')}
            variant="danger"
            processing={processing}
            keepOpenOnConfirm
            onConfirm={revoke}
        />
    );
}
