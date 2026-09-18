import { Form } from '@inertiajs/react';
import { useState } from 'react';
import InputError from '@/components/input-error';
import AssigneePicker from '@/components/projects/assignee-picker';
import { Button } from '@/components/ui/button';
import { Input } from '@/components/ui/input';
import { Label } from '@/components/ui/label';
import { SheetFooter } from '@/components/ui/sheet';
import { Spinner } from '@/components/ui/spinner';
import { Textarea } from '@/components/ui/textarea';
import { store } from '@/routes/projects/tasks';
import type { ProjectMember } from '@/types/projects';

type Props = {
    readonly onOpenChange: (open: boolean) => void;
    readonly organization: { slug: string };
    readonly project: { id: number };
    readonly members: ProjectMember[];
};

export default function ManualTaskTab({
    onOpenChange,
    organization,
    project,
    members,
}: Props) {
    const [assigneeId, setAssigneeId] = useState<number | null>(null);

    return (
        <Form
            {...store.form({
                organization: organization.slug,
                project: project.id,
            })}
            resetOnSuccess
            disableWhileProcessing
            onSuccess={() => onOpenChange(false)}
            className="flex h-full flex-col"
        >
            {({ processing, errors }) => (
                <>
                    <div className="flex flex-1 flex-col gap-6 overflow-y-auto p-6">
                        <p className="text-sm text-muted-foreground">
                            Describe the work your team will track time against.
                            Only project members can be assigned.
                        </p>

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
                                className="h-24 resize-none"
                                aria-invalid={Boolean(errors.description)}
                            />
                            <InputError message={errors.description} />
                        </div>

                        <input
                            type="hidden"
                            name="assigned_user_id"
                            value={assigneeId ?? ''}
                        />

                        <AssigneePicker
                            members={members}
                            value={assigneeId}
                            onChange={setAssigneeId}
                            error={errors.assigned_user_id}
                        />
                    </div>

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
                            Add task
                        </Button>
                    </SheetFooter>
                </>
            )}
        </Form>
    );
}
