import { Form } from '@inertiajs/react';
import { useState } from 'react';
import Heading from '@/components/heading';
import { Button } from '@/components/ui/button';
import {
    Dialog,
    DialogClose,
    DialogContent,
    DialogDescription,
    DialogFooter,
    DialogTitle,
    DialogTrigger,
} from '@/components/ui/dialog';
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
    const [confirmationName, setConfirmationName] = useState('');

    return (
        <div className="space-y-6">
            <Heading
                variant="small"
                title="Delete organization"
                description="Delete this organization and all of its resources"
            />
            <div className="space-y-4 rounded-lg border border-red-100 bg-red-50 p-4 dark:border-red-200/10 dark:bg-red-700/10">
                <div className="relative space-y-0.5 text-red-600 dark:text-red-100">
                    <p className="font-medium">Warning</p>
                    <p className="text-sm">
                        Please proceed with caution, this cannot be undone.
                    </p>
                </div>

                <Dialog onOpenChange={() => setConfirmationName('')}>
                    <DialogTrigger asChild>
                        <Button
                            variant="destructive"
                            data-test="delete-organization-button"
                        >
                            Delete organization
                        </Button>
                    </DialogTrigger>

                    <DialogContent className="max-h-[calc(100dvh-2rem)] overflow-y-auto">
                        <DialogTitle className="pr-6 leading-snug wrap-anywhere">
                            Delete {organization.name}?
                        </DialogTitle>

                        <DialogDescription>
                            This action is permanent and cannot be undone. The
                            following will be removed:
                        </DialogDescription>

                        <ul className="list-disc space-y-1 pl-5 text-sm text-muted-foreground">
                            <li>Members</li>
                            <li>Projects</li>
                            <li>Tasks</li>
                            <li>Tracked time</li>
                            <li>Screenshots</li>
                        </ul>

                        <p className="text-sm wrap-anywhere text-muted-foreground">
                            Type <strong>{organization.name}</strong> to
                            confirm.
                        </p>

                        <Form
                            {...destroy.form({
                                organization: organization.slug,
                            })}
                            options={{ preserveScroll: true }}
                            resetOnSuccess
                            className="space-y-6 pt-4"
                        >
                            {({ processing }) => (
                                <>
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

                                    <DialogFooter className="gap-2">
                                        <DialogClose asChild>
                                            <Button
                                                variant="ghost"
                                                onClick={() =>
                                                    setConfirmationName('')
                                                }
                                            >
                                                Cancel
                                            </Button>
                                        </DialogClose>

                                        <Button
                                            type="submit"
                                            variant="destructive"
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
                                    </DialogFooter>
                                </>
                            )}
                        </Form>
                    </DialogContent>
                </Dialog>
            </div>
        </div>
    );
}
