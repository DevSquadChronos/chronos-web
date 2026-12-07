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

type Props = {
    readonly open: boolean;
    readonly onOpenChange: (open: boolean) => void;
    readonly email: string;
    readonly onConfirm: () => void;
};

export default function ResendInvitationDialog({
    open,
    onOpenChange,
    email,
    onConfirm,
}: Props) {
    const { t } = useTranslation();

    return (
        <AlertDialog open={open} onOpenChange={onOpenChange}>
            <AlertDialogContent>
                <AlertDialogHeader>
                    <AlertDialogTitle>
                        {t('Resend invitation?')}
                    </AlertDialogTitle>
                    <AlertDialogDescription>
                        {t(
                            "This sends a new invitation email to {{email}} and resets the link's expiration.",
                            {
                                email,
                            },
                        )}
                    </AlertDialogDescription>
                </AlertDialogHeader>
                <AlertDialogFooter>
                    <AlertDialogCancel>{t('Close')}</AlertDialogCancel>
                    <AlertDialogAction onClick={onConfirm}>
                        {t('Resend invitation')}
                    </AlertDialogAction>
                </AlertDialogFooter>
            </AlertDialogContent>
        </AlertDialog>
    );
}
