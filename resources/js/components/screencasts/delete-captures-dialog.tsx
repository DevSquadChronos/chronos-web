import { useForm } from '@inertiajs/react';
import { Trash2 } from 'lucide-react';
import {
    AlertDialog,
    AlertDialogAction,
    AlertDialogCancel,
    AlertDialogContent,
    AlertDialogDescription,
    AlertDialogFooter,
    AlertDialogHeader,
    AlertDialogTitle,
    AlertDialogTrigger,
} from '@/components/ui/alert-dialog';
import { Button } from '@/components/ui/button';
import { Spinner } from '@/components/ui/spinner';
import { destroy } from '@/routes/screencasts';

type Props = Readonly<{
    organization: string;
    memberId: number;
    selectedIds: number[];
    selectedCaptureCount: number;
    onDeleted: () => void;
}>;

export default function DeleteCapturesDialog({
    organization,
    memberId,
    selectedIds,
    selectedCaptureCount,
    onDeleted,
}: Props) {
    const { delete: destroyCaptures, processing, transform } = useForm({});

    function submit() {
        transform(() => ({ ids: selectedIds, member: memberId }));
        destroyCaptures(destroy.url({ organization }), {
            preserveScroll: true,
            only: ['captures', 'filterCounts'],
            onSuccess: onDeleted,
        });
    }

    return (
        <AlertDialog>
            <AlertDialogTrigger asChild>
                <Button
                    className="w-fit focus-visible:ring-0!"
                    variant="link"
                    size="icon-sm"
                    aria-label={`Delete ${selectedCaptureCount} capture${selectedCaptureCount === 1 ? '' : 's'}`}
                >
                    <Trash2 />
                </Button>
            </AlertDialogTrigger>

            <AlertDialogContent>
                <AlertDialogHeader>
                    <AlertDialogTitle>
                        Delete {selectedCaptureCount} capture
                        {selectedCaptureCount === 1 ? '' : 's'}?
                    </AlertDialogTitle>
                    <AlertDialogDescription>
                        The selected captures and their time stamps will be
                        removed from this day. This can be recovered by an
                        administrator if needed.
                    </AlertDialogDescription>
                </AlertDialogHeader>

                <AlertDialogFooter>
                    <AlertDialogCancel>Cancel</AlertDialogCancel>
                    <AlertDialogAction
                        variant="danger"
                        disabled={processing}
                        onClick={(event) => {
                            event.preventDefault();
                            submit();
                        }}
                    >
                        {processing && <Spinner />}
                        Delete
                    </AlertDialogAction>
                </AlertDialogFooter>
            </AlertDialogContent>
        </AlertDialog>
    );
}
