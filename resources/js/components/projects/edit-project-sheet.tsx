import { Form } from '@inertiajs/react';
import InputError from '@/components/input-error';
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
import { Textarea } from '@/components/ui/textarea';
import { update } from '@/routes/projects';
import type { Project } from '@/types/projects';

type Props = {
    readonly open: boolean;
    readonly onOpenChange: (open: boolean) => void;
    readonly organization: { slug: string };
    readonly project: Project;
};

export default function EditProjectSheet({
    open,
    onOpenChange,
    organization,
    project,
}: Props) {
    return (
        <Sheet open={open} onOpenChange={onOpenChange}>
            <SheetContent className="flex w-full flex-col gap-0 p-0 sm:max-w-md">
                <SheetHeader className="p-6">
                    <SheetTitle>Edit project</SheetTitle>
                    <SheetDescription>
                        Update the name and description. Everyone in the
                        organization sees these changes.
                    </SheetDescription>
                </SheetHeader>

                <Form
                    key={project.id}
                    {...update.form({
                        organization: organization.slug,
                        project: project.id,
                    })}
                    disableWhileProcessing
                    onSuccess={() => onOpenChange(false)}
                    className="flex min-h-0 flex-1 flex-col"
                >
                    {({ processing, errors }) => (
                        <>
                            <SheetBody>
                                <div className="grid gap-2">
                                    <Label htmlFor="edit-project-name">
                                        Project name
                                    </Label>
                                    <Input
                                        id="edit-project-name"
                                        maxLength={255}
                                        type="text"
                                        required
                                        autoFocus
                                        name="name"
                                        defaultValue={project.name}
                                        aria-invalid={Boolean(errors.name)}
                                    />
                                    <InputError message={errors.name} />
                                </div>

                                <div className="grid gap-2">
                                    <Label htmlFor="edit-project-description">
                                        Description
                                        <span className="font-normal text-muted-foreground">
                                            Optional
                                        </span>
                                    </Label>
                                    <Textarea
                                        id="edit-project-description"
                                        maxLength={1000}
                                        name="description"
                                        rows={5}
                                        className="field-sizing-fixed h-32 resize-none"
                                        placeholder="What is this project for?"
                                        defaultValue={project.description ?? ''}
                                        aria-invalid={Boolean(
                                            errors.description,
                                        )}
                                    />
                                    <InputError message={errors.description} />
                                </div>
                            </SheetBody>

                            <SheetFooter>
                                <Button
                                    type="button"
                                    variant="outline-neutral"
                                    onClick={() => onOpenChange(false)}
                                >
                                    Cancel
                                </Button>
                                <Button type="submit">
                                    {processing && <Spinner />}
                                    Save changes
                                </Button>
                            </SheetFooter>
                        </>
                    )}
                </Form>
            </SheetContent>
        </Sheet>
    );
}
