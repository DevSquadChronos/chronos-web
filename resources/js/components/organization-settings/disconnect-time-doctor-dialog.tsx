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
        <AlertDialog open={open} onOpenChange={onOpenChange}>
            <AlertDialogContent>
                <AlertDialogHeader>
                    <AlertDialogTitle>
                        {t('Disconnect Time Doctor?')}
                    </AlertDialogTitle>
                    <AlertDialogDescription>
                        {importActive &&
                            `${t('An import is running and will be cancelled.')} `}
                        {t(
                            'Stored Time Doctor credentials are removed. Users, projects, tasks and time entries already imported stay in Chronos. You can connect again at any time.',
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
