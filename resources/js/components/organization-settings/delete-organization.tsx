import { useForm } from '@inertiajs/react';
import { Trash2 } from 'lucide-react';
import { useRef, useState } from 'react';
import InputError from '@/components/input-error';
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
import { Input } from '@/components/ui/input';
import { Label } from '@/components/ui/label';
import { Spinner } from '@/components/ui/spinner';
import { destroy } from '@/routes/organization';

type Props = {
    readonly organization: {
        name: string;
        slug: string;
    };
};

export default function DeleteOrganization({ organization }: Props) {
    const [open, setOpen] = useState(false);
    const nameInput = useRef<HTMLInputElement>(null);
    const {
        data,
        setData,
        delete: destroyOrganization,
        processing,
        errors,
        reset,
        clearErrors,
    } = useForm({ name: '' });

    function handleOpenChange(next: boolean) {
        setOpen(next);

        if (!next) {
            clearErrors();
            reset('name');
        }
    }

    function submit() {
        destroyOrganization(destroy.url({ organization: organization.slug }), {
            preserveScroll: true,
            onError: () => nameInput.current?.focus(),
            onSuccess: () => setOpen(false),
        });
    }

    return (
        <div className="flex shrink-0 flex-col items-start gap-4 self-stretch sm:min-h-[100px] sm:flex-row sm:items-center sm:justify-between">
            <div className="space-y-0.5">
                <p className="text-sm font-medium">Delete this organization</p>
                <p className="text-sm text-slate-600 dark:text-slate-300">
                    Permanently removes members, projects, tasks, tracked hours
                    and screenshots. This can&apos;t be undone.
                </p>
            </div>

            <AlertDialog open={open} onOpenChange={handleOpenChange}>
                <AlertDialogTrigger asChild>
                    <Button
                        type="button"
                        variant="danger"
                        data-test="delete-organization-button"
                    >
                        <Trash2 />
                        Delete organization
                    </Button>
                </AlertDialogTrigger>

                <AlertDialogContent>
                    <AlertDialogHeader>
                        <AlertDialogTitle className="wrap-anywhere">
                            Delete {organization.name}?
                        </AlertDialogTitle>
                        <AlertDialogDescription>
                            This action is permanent and cannot be undone. The
                            following will be removed:
                        </AlertDialogDescription>
                    </AlertDialogHeader>

                    <ul className="list-disc space-y-1 pl-5 text-sm text-muted-foreground">
                        <li>Members</li>
                        <li>Projects</li>
                        <li>Tasks</li>
                        <li>Tracked time</li>
                        <li>Screenshots</li>
                    </ul>

                    <p className="text-sm wrap-anywhere text-muted-foreground">
                        Type <strong>{organization.name}</strong> to confirm.
                    </p>

                    <div className="grid gap-2">
                        <Label htmlFor="name" className="sr-only">
                            Organization name
                        </Label>
                        <Input
                            id="name"
                            name="name"
                            ref={nameInput}
                            value={data.name}
                            onChange={(event) =>
                                setData('name', event.target.value)
                            }
                            autoComplete="off"
                            onKeyDown={(event) => {
                                if (event.key === 'Enter') {
                                    event.preventDefault();
                                    submit();
                                }
                            }}
                        />
                        <InputError message={errors.name} />
                    </div>

                    <AlertDialogFooter>
                        <AlertDialogCancel>Cancel</AlertDialogCancel>
                        <AlertDialogAction
                            variant="danger"
                            data-test="confirm-delete-organization-button"
                            onClick={(event) => {
                                event.preventDefault();
                                submit();
                            }}
                        >
                            {processing && <Spinner />}
                            Delete organization
                        </AlertDialogAction>
                    </AlertDialogFooter>
                </AlertDialogContent>
            </AlertDialog>
        </div>
    );
}
