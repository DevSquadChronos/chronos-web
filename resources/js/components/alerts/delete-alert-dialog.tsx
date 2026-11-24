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
        <AlertDialog open={open} onOpenChange={onOpenChange}>
            <AlertDialogContent>
                <AlertDialogHeader>
                    <AlertDialogTitle>
                        {t('alerts.delete.title', { name: alert.name })}
                    </AlertDialogTitle>
                    <AlertDialogDescription>
                        {t('alerts.delete.description')}
                    </AlertDialogDescription>
                </AlertDialogHeader>
                <AlertDialogFooter>
                    <AlertDialogCancel>{t('common.cancel')}</AlertDialogCancel>
                    <AlertDialogAction
                        variant="danger"
                        disabled={processing}
                        onClick={(event) => {
                            event.preventDefault();
                            destroy();
                        }}
                    >
                        {processing && <Spinner />}
                        {t('alerts.delete.confirm')}
                    </AlertDialogAction>
                </AlertDialogFooter>
            </AlertDialogContent>
        </AlertDialog>
    );
}
