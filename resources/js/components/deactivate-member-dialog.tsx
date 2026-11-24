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
    readonly name: string;
    readonly organizationName: string;
    readonly onConfirm: () => void;
};

export default function DeactivateMemberDialog({
    open,
    onOpenChange,
    name,
    organizationName,
    onConfirm,
}: Props) {
    const { t } = useTranslation();

    return (
        <AlertDialog open={open} onOpenChange={onOpenChange}>
            <AlertDialogContent>
                <AlertDialogHeader>
                    <AlertDialogTitle>
                        {t('members.dialogs.deactivate.title', { name })}
                    </AlertDialogTitle>
                    <AlertDialogDescription>
                        {t('members.dialogs.deactivate.description', {
                            name,
                            organization: organizationName,
                        })}
                    </AlertDialogDescription>
                </AlertDialogHeader>
                <AlertDialogFooter>
                    <AlertDialogCancel>{t('common.close')}</AlertDialogCancel>
                    <AlertDialogAction variant="danger" onClick={onConfirm}>
                        {t('members.rowActions.deactivate')}
                    </AlertDialogAction>
                </AlertDialogFooter>
            </AlertDialogContent>
        </AlertDialog>
    );
}
