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

export default function CancelInvitationDialog({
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
                        {t('Cancel invitation?')}
                    </AlertDialogTitle>
                    <AlertDialogDescription>
                        {t(
                            'This cancels the invitation sent to {{email}}. Their invite link will stop working.',
                            {
                                email,
                            },
                        )}
                    </AlertDialogDescription>
                </AlertDialogHeader>
                <AlertDialogFooter>
                    <AlertDialogCancel>{t('Close')}</AlertDialogCancel>
                    <AlertDialogAction variant="danger" onClick={onConfirm}>
                        {t('Cancel invitation')}
                    </AlertDialogAction>
                </AlertDialogFooter>
            </AlertDialogContent>
        </AlertDialog>
    );
}
