import { Form } from '@inertiajs/react';
import InputError from '@/components/input-error';
import { Button } from '@/components/ui/button';
import {
    Dialog,
    DialogContent,
    DialogDescription,
    DialogFooter,
    DialogHeader,
    DialogTitle,
} from '@/components/ui/dialog';
import { Input } from '@/components/ui/input';
import { Label } from '@/components/ui/label';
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

export default function EditProjectDialog({
    open,
    onOpenChange,
    organization,
    project,
}: Props) {
    return (
        <Dialog open={open} onOpenChange={onOpenChange}>
            <DialogContent>
                <DialogHeader>
                    <DialogTitle>Edit project</DialogTitle>
                    <DialogDescription>
                        Update the name and description. Everyone in the
                        organization sees these changes.
                    </DialogDescription>
                </DialogHeader>

                <Form
                    key={project.id}
                    {...update.form({
                        organization: organization.slug,
                        project: project.id,
                    })}
                    disableWhileProcessing
                    onSuccess={() => onOpenChange(false)}
                    className="grid gap-6"
                >
                    {({ processing, errors }) => (
                        <>
                            <div className="grid gap-2">
                                <Label htmlFor="edit-project-name">
                                    Project name
                                </Label>
                                <Input
                                    id="edit-project-name"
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
                                    name="description"
                                    rows={3}
                                    placeholder="What is this project for?"
                                    defaultValue={project.description ?? ''}
                                    aria-invalid={Boolean(errors.description)}
                                />
                                <InputError message={errors.description} />
                            </div>

                            <DialogFooter>
                                <Button
                                    type="button"
                                    variant="outline"
                                    onClick={() => onOpenChange(false)}
                                >
                                    Cancel
                                </Button>
                                <Button type="submit">
                                    {processing && <Spinner />}
                                    Save changes
                                </Button>
                            </DialogFooter>
                        </>
                    )}
                </Form>
            </DialogContent>
        </Dialog>
    );
}
