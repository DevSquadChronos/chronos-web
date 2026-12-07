import { useForm } from '@inertiajs/react';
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
        <AlertDialog open={open} onOpenChange={onOpenChange}>
            <AlertDialogContent>
                <AlertDialogHeader>
                    <AlertDialogTitle>
                        {t('Revoke the MCP token?')}
                    </AlertDialogTitle>
                    <AlertDialogDescription>
                        {t(
                            'Every AI assistant using this token loses access to Chronos immediately. You can create a new token at any time.',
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
                            revoke();
                        }}
                    >
                        {processing && <Spinner />}
                        {t('Revoke')}
                    </AlertDialogAction>
                </AlertDialogFooter>
            </AlertDialogContent>
        </AlertDialog>
    );
}
