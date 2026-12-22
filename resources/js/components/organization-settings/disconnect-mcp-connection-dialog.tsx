import { useForm } from '@inertiajs/react';
import { useState } from 'react';
import { useTranslation } from 'react-i18next';
import ConfirmDialog from '@/components/confirm-dialog';
import { destroy } from '@/routes/integrations/mcp/connections';

type Props = {
    readonly connection: { readonly id: string; readonly name: string } | null;
    readonly onClose: () => void;
    readonly organization: { readonly slug: string };
};

export default function DisconnectMcpConnectionDialog({
    connection,
    onClose,
    organization,
}: Props) {
    const { t } = useTranslation();
    const { submit, processing } = useForm();
    const [name, setName] = useState(connection?.name ?? '');

    if (connection !== null && connection.name !== name) {
        setName(connection.name);
    }

    function disconnect() {
        if (connection === null) {
            return;
        }

        submit(
            'delete',
            destroy.url({
                organization: organization.slug,
                client: connection.id,
            }),
            {
                preserveScroll: true,
                onSuccess: onClose,
            },
        );
    }

    return (
        <ConfirmDialog
            open={connection !== null}
            onOpenChange={(open) => !open && onClose()}
            title={t('Disconnect {{name}}?', { name })}
            description={t(
                'It loses access to Chronos right away, in all your organizations. You can connect it again from the assistant at any time.',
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
