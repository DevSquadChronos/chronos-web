import { Form } from '@inertiajs/react';
import { useState } from 'react';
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
import {
    Select,
    SelectContent,
    SelectItem,
    SelectTrigger,
    SelectValue,
} from '@/components/ui/select';
import { Spinner } from '@/components/ui/spinner';
import { Textarea } from '@/components/ui/textarea';
import { store } from '@/routes/projects/tasks';
import type { ProjectMember } from '@/types/projects';

const UNASSIGNED = 'unassigned';

type Props = {
    readonly open: boolean;
    readonly onOpenChange: (open: boolean) => void;
    readonly organization: { slug: string };
    readonly project: { id: number };
    readonly members: ProjectMember[];
};

export default function CreateProjectTaskDialog({
    open,
    onOpenChange,
    organization,
    project,
    members,
}: Props) {
    const [assignee, setAssignee] = useState(UNASSIGNED);

    function handleOpenChange(nextOpen: boolean) {
        if (!nextOpen) {
            setAssignee(UNASSIGNED);
        }

        onOpenChange(nextOpen);
    }

    return (
        <Dialog open={open} onOpenChange={handleOpenChange}>
            <DialogContent>
                <DialogHeader>
                    <DialogTitle>Add task</DialogTitle>
                    <DialogDescription>
                        Describe the work your team will track time against.
                        Only project members can be assigned.
                    </DialogDescription>
                </DialogHeader>

                <Form
                    {...store.form({
                        organization: organization.slug,
                        project: project.id,
                    })}
                    transform={(data) => ({
                        ...data,
                        assigned_user_id:
                            data.assigned_user_id === UNASSIGNED
                                ? null
                                : data.assigned_user_id,
                    })}
                    resetOnSuccess
                    disableWhileProcessing
                    onSuccess={() => handleOpenChange(false)}
                    className="grid gap-6"
                >
                    {({ processing, errors }) => (
                        <>
                            <div className="grid gap-2">
                                <Label htmlFor="create-task-title">Title</Label>
                                <Input
                                    id="create-task-title"
                                    type="text"
                                    required
                                    autoFocus
                                    name="title"
                                    placeholder="Design the landing page"
                                    aria-invalid={Boolean(errors.title)}
                                />
                                <InputError message={errors.title} />
                            </div>

                            <div className="grid gap-2">
                                <Label htmlFor="create-task-description">
                                    Description
                                    <span className="font-normal text-muted-foreground">
                                        Optional
                                    </span>
                                </Label>
                                <Textarea
                                    id="create-task-description"
                                    name="description"
                                    rows={3}
                                    placeholder="What needs to be done?"
                                    aria-invalid={Boolean(errors.description)}
                                />
                                <InputError message={errors.description} />
                            </div>

                            <div className="grid gap-2">
                                <Label htmlFor="create-task-assignee">
                                    Assignee
                                    <span className="font-normal text-muted-foreground">
                                        Optional
                                    </span>
                                </Label>
                                <Select
                                    name="assigned_user_id"
                                    value={assignee}
                                    onValueChange={setAssignee}
                                >
                                    <SelectTrigger
                                        id="create-task-assignee"
                                        className="w-full"
                                        aria-invalid={Boolean(
                                            errors.assigned_user_id,
                                        )}
                                    >
                                        <SelectValue placeholder="Unassigned" />
                                    </SelectTrigger>
                                    <SelectContent>
                                        <SelectItem value={UNASSIGNED}>
                                            Unassigned
                                        </SelectItem>
                                        {members.map((member) => (
                                            <SelectItem
                                                key={member.id}
                                                value={String(member.id)}
                                            >
                                                {member.name}
                                            </SelectItem>
                                        ))}
                                    </SelectContent>
                                </Select>
                                <InputError message={errors.assigned_user_id} />
                            </div>

                            <DialogFooter>
                                <Button
                                    type="button"
                                    variant="outline"
                                    onClick={() => handleOpenChange(false)}
                                >
                                    Cancel
                                </Button>
                                <Button type="submit">
                                    {processing && <Spinner />}
                                    Add task
                                </Button>
                            </DialogFooter>
                        </>
                    )}
                </Form>
            </DialogContent>
        </Dialog>
    );
}
