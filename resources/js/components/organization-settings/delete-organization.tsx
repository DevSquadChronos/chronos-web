import { Form } from '@inertiajs/react';
import { Trash2 } from 'lucide-react';
import { useState } from 'react';
import { Button } from '@/components/ui/button';
import { Input } from '@/components/ui/input';
import { Label } from '@/components/ui/label';
import {
    Sheet,
    SheetBody,
    SheetContent,
    SheetDescription,
    SheetFooter,
    SheetHeader,
    SheetTitle,
} from '@/components/ui/sheet';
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
    const [confirmationName, setConfirmationName] = useState('');

    function handleOpenChange(next: boolean) {
        setOpen(next);

        if (!next) {
            setConfirmationName('');
        }
    }

    return (
        <div className="flex h-[100px] shrink-0 items-center justify-between gap-4 self-stretch">
            <div className="space-y-0.5">
                <p className="text-sm font-medium">Delete this organization</p>
                <p className="text-sm text-slate-600 dark:text-slate-300">
                    Permanently removes members, projects, tasks, tracked hours
                    and screenshots. This can&apos;t be undone.
                </p>
            </div>

            <Button
                type="button"
                variant="danger"
                data-test="delete-organization-button"
                onClick={() => setOpen(true)}
            >
                <Trash2 />
                Delete organization
            </Button>

            <Sheet open={open} onOpenChange={handleOpenChange}>
                <SheetContent className="flex w-full flex-col gap-0 p-0 sm:max-w-md">
                    <SheetHeader className="p-6">
                        <SheetTitle className="wrap-anywhere">
                            Delete {organization.name}?
                        </SheetTitle>
                        <SheetDescription>
                            This action is permanent and cannot be undone. The
                            following will be removed:
                        </SheetDescription>
                    </SheetHeader>

                    <Form
                        {...destroy.form({
                            organization: organization.slug,
                        })}
                        options={{ preserveScroll: true }}
                        resetOnSuccess
                        className="flex min-h-0 flex-1 flex-col"
                    >
                        {({ processing }) => (
                            <>
                                <SheetBody>
                                    <ul className="list-disc space-y-1 pl-5 text-sm text-muted-foreground">
                                        <li>Members</li>
                                        <li>Projects</li>
                                        <li>Tasks</li>
                                        <li>Tracked time</li>
                                        <li>Screenshots</li>
                                    </ul>

                                    <p className="text-sm wrap-anywhere text-muted-foreground">
                                        Type{' '}
                                        <strong>{organization.name}</strong> to
                                        confirm.
                                    </p>

                                    <div className="grid gap-2">
                                        <Label
                                            htmlFor="name"
                                            className="sr-only"
                                        >
                                            Organization name
                                        </Label>
                                        <Input
                                            id="name"
                                            name="name"
                                            value={confirmationName}
                                            onChange={(event) =>
                                                setConfirmationName(
                                                    event.target.value,
                                                )
                                            }
                                            autoComplete="off"
                                        />
                                    </div>
                                </SheetBody>

                                <SheetFooter>
                                    <Button
                                        type="button"
                                        variant="ghost"
                                        onClick={() => setOpen(false)}
                                    >
                                        Cancel
                                    </Button>

                                    <Button
                                        type="submit"
                                        variant="danger"
                                        disabled={
                                            processing ||
                                            confirmationName !==
                                                organization.name
                                        }
                                        data-test="confirm-delete-organization-button"
                                    >
                                        {processing && <Spinner />}
                                        Delete organization
                                    </Button>
                                </SheetFooter>
                            </>
                        )}
                    </Form>
                </SheetContent>
            </Sheet>
        </div>
    );
}
