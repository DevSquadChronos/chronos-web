import { useForm } from '@inertiajs/react';
import { useState } from 'react';
import { useTranslation } from 'react-i18next';
import {
    AlertDialog,
    AlertDialogAction,
    AlertDialogCancel,
    AlertDialogContent,
    AlertDialogDescription,
    AlertDialogFooter,
    AlertDialogHeader,
    AlertDialogTitle,
} from '@/components/ui/alert-dialog';
import { Spinner } from '@/components/ui/spinner';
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
        <AlertDialog
            open={connection !== null}
            onOpenChange={(open) => !open && onClose()}
        >
            <AlertDialogContent>
                <AlertDialogHeader>
                    <AlertDialogTitle>
                        {t('Disconnect {{name}}?', { name })}
                    </AlertDialogTitle>
                    <AlertDialogDescription>
                        {t(
                            'It loses access to Chronos immediately, in all your organizations. You can connect it again from the assistant at any time.',
                        )}
                    </AlertDialogDescription>
                </AlertDialogHeader>
                <AlertDialogFooter>
                    <AlertDialogCancel>{t('Cancel')}</AlertDialogCancel>
                    <AlertDialogAction
                        variant="danger"
                        disabled={processing}
                        onClick={(event) => {
                            event.preventDefault();
                            disconnect();
                        }}
                    >
                        {processing && <Spinner />}
                        {t('Disconnect')}
                    </AlertDialogAction>
                </AlertDialogFooter>
            </AlertDialogContent>
        </AlertDialog>
    );
}
