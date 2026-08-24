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
import { destroy } from '@/routes/projects/jira';

type Props = {
    readonly open: boolean;
    readonly onOpenChange: (open: boolean) => void;
    readonly organization: { slug: string };
    readonly project: { id: number };
    readonly jiraProjectKey: string;
};

export default function DisconnectJiraDialog({
    open,
    onOpenChange,
    organization,
    project,
    jiraProjectKey,
}: Props) {
    const { submit, processing } = useForm();

    function disconnect() {
        submit(
            'delete',
            destroy.url({
                organization: organization.slug,
                project: project.id,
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
                    <AlertDialogTitle>Disconnect Jira?</AlertDialogTitle>
                    <AlertDialogDescription>
                        Syncing with {jiraProjectKey} stops right away. Tasks
                        already imported from Jira stay in this project —
                        disconnecting does not remove them. To sync again you
                        will reconnect with the Jira site, Atlassian account and
                        a new API token.
                    </AlertDialogDescription>
                </AlertDialogHeader>
                <AlertDialogFooter>
                    <AlertDialogCancel>Cancel</AlertDialogCancel>
                    <AlertDialogAction
                        variant="destructive"
                        disabled={processing}
                        onClick={(event) => {
                            event.preventDefault();
                            disconnect();
                        }}
                    >
                        {processing && <Spinner />}
                        Disconnect Jira
                    </AlertDialogAction>
                </AlertDialogFooter>
            </AlertDialogContent>
        </AlertDialog>
    );
}
