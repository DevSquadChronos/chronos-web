import { router } from '@inertiajs/react';
import { useState } from 'react';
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
import { destroy } from '@/routes/allowed-domains';
import type { AllowedDomain } from '@/types/members';

type Props = {
    readonly open: boolean;
    readonly onOpenChange: (open: boolean) => void;
    readonly organizationSlug: string;
    readonly allowedDomain: AllowedDomain;
    readonly onSuccess?: () => void;
};

export default function RemoveAllowedDomainDialog({
    open,
    onOpenChange,
    organizationSlug,
    allowedDomain,
    onSuccess,
}: Props) {
    const [processing, setProcessing] = useState(false);

    function handleOpenChange(nextOpen: boolean) {
        if (!nextOpen && processing) {
            return;
        }

        onOpenChange(nextOpen);
    }

    function confirmRemove() {
        setProcessing(true);

        router.delete(
            destroy.url({
                organization: organizationSlug,
                allowedDomain: allowedDomain.id,
            }),
            {
                preserveScroll: true,
                onSuccess: () => onSuccess?.(),
                onFinish: () => setProcessing(false),
            },
        );
    }

    return (
        <AlertDialog open={open} onOpenChange={handleOpenChange}>
            <AlertDialogContent>
                <AlertDialogHeader>
                    <AlertDialogTitle>
                        Remove @{allowedDomain.domain}?
                    </AlertDialogTitle>
                    <AlertDialogDescription>
                        Nobody new will be able to join with a Google account on
                        this domain. People who already joined through it keep
                        their access and their role.
                    </AlertDialogDescription>
                </AlertDialogHeader>
                <AlertDialogFooter>
                    <AlertDialogCancel disabled={processing}>
                        Cancel
                    </AlertDialogCancel>
                    <AlertDialogAction
                        variant="destructive"
                        disabled={processing}
                        onClick={confirmRemove}
                    >
                        {processing && <Spinner />}
                        Remove domain
                    </AlertDialogAction>
                </AlertDialogFooter>
            </AlertDialogContent>
        </AlertDialog>
    );
}
