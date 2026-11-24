import { router } from '@inertiajs/react';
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
        <AlertDialog open={open} onOpenChange={onOpenChange}>
            <AlertDialogContent>
                <AlertDialogHeader>
                    <AlertDialogTitle>
                        {t('orgSettings.integrations.regenerateTitle')}
                    </AlertDialogTitle>
                    <AlertDialogDescription>
                        {t('orgSettings.integrations.regenerateDescription')}
                    </AlertDialogDescription>
                </AlertDialogHeader>
                <AlertDialogFooter>
                    <AlertDialogCancel>{t('common.cancel')}</AlertDialogCancel>
                    <AlertDialogAction
                        disabled={processing}
                        onClick={(event) => {
                            event.preventDefault();
                            regenerate();
                        }}
                    >
                        {processing && <Spinner />}
                        {t('orgSettings.integrations.regenerateKey')}{' '}
                    </AlertDialogAction>
                </AlertDialogFooter>
            </AlertDialogContent>
        </AlertDialog>
    );
}
