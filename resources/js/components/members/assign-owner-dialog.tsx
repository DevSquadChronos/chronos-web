import { useForm } from '@inertiajs/react';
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
import { OWNER_ROLE } from '@/lib/roles';
import { update as updateRole } from '@/routes/members/role';

type Props = {
    readonly open: boolean;
    readonly onOpenChange: (open: boolean) => void;
    readonly organization: { slug: string };
    readonly member: { id: number; name: string };
};

export default function AssignOwnerDialog({
    open,
    onOpenChange,
    organization,
    member,
}: Props) {
    const { submit, processing } = useForm({ role: OWNER_ROLE });

    function assignOwner() {
        submit(
            'patch',
            updateRole.url({
                organization: organization.slug,
                user: member.id,
            }),
            {
                preserveScroll: true,
                onSuccess: () => onOpenChange(false),
            },
        );
    }

    return (
        <AlertDialog open={open} onOpenChange={onOpenChange}>
            <AlertDialogContent>
                <AlertDialogHeader>
                    <AlertDialogTitle>
                        Make {member.name} an Owner?
                    </AlertDialogTitle>
                    <AlertDialogDescription>
                        Owners get full access to this organization, including
                        deleting it and everything in it. This cannot be undone:
                        once someone is an Owner, their role can no longer be
                        changed or removed — not by you, and not by any other
                        Owner.
                    </AlertDialogDescription>
                </AlertDialogHeader>
                <AlertDialogFooter>
                    <AlertDialogCancel>Cancel</AlertDialogCancel>
                    <AlertDialogAction
                        variant="destructive"
                        disabled={processing}
                        data-test="confirm-assign-owner-button"
                        onClick={(event) => {
                            event.preventDefault();
                            assignOwner();
                        }}
                    >
                        {processing && <Spinner />}
                        Make Owner
                    </AlertDialogAction>
                </AlertDialogFooter>
            </AlertDialogContent>
        </AlertDialog>
    );
}
