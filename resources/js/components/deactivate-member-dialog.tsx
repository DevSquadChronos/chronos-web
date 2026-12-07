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
                        {t('Deactivate {{name}}?', { name })}
                    </AlertDialogTitle>
                    <AlertDialogDescription>
                        {t(
                            '{{name}} loses access to {{organization}} straight away and stops appearing when people pick members. Their account and everything they worked on stay untouched, and you can reactivate them later.',
                            {
                                name,
                                organization: organizationName,
                            },
                        )}
                    </AlertDialogDescription>
                </AlertDialogHeader>
                <AlertDialogFooter>
                    <AlertDialogCancel>{t('Close')}</AlertDialogCancel>
                    <AlertDialogAction variant="danger" onClick={onConfirm}>
                        {t('Deactivate member')}
                    </AlertDialogAction>
                </AlertDialogFooter>
            </AlertDialogContent>
        </AlertDialog>
    );
}
