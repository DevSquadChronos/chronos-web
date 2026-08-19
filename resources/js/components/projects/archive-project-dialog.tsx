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
import { store as archiveProject } from '@/routes/projects/archive';
import type { Project } from '@/types/projects';

type Props = {
    readonly open: boolean;
    readonly onOpenChange: (open: boolean) => void;
    readonly organization: { slug: string };
    readonly project: Project;
};

export default function ArchiveProjectDialog({
    open,
    onOpenChange,
    organization,
    project,
}: Props) {
    const { submit, processing } = useForm();

    function archive() {
        submit(
            'post',
            archiveProject.url({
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
                    <AlertDialogTitle>Archive this project?</AlertDialogTitle>
                    <AlertDialogDescription>
                        {project.name} moves to the archived tab and stops
                        showing up where people pick a project. Its tasks and
                        time entries are kept.
                    </AlertDialogDescription>
                </AlertDialogHeader>
                <AlertDialogFooter>
                    <AlertDialogCancel>Cancel</AlertDialogCancel>
                    <AlertDialogAction
                        disabled={processing}
                        onClick={(event) => {
                            event.preventDefault();
                            archive();
                        }}
                    >
                        {processing && <Spinner />}
                        Archive project
                    </AlertDialogAction>
                </AlertDialogFooter>
            </AlertDialogContent>
        </AlertDialog>
    );
}
