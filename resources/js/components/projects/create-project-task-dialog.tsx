import { Form } from '@inertiajs/react';
import { Check } from 'lucide-react';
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
import { Spinner } from '@/components/ui/spinner';
import { Textarea } from '@/components/ui/textarea';
import UserAvatar from '@/components/user-avatar';
import { cn } from '@/lib/utils';
import { store } from '@/routes/projects/tasks';
import type { ProjectMember } from '@/types/projects';

const OPTION_CLASSES =
    'flex w-full items-center justify-between gap-3 rounded-lg px-2 py-2 text-left hover:bg-muted/60';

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
    const [assigneeId, setAssigneeId] = useState<number | null>(null);
    const [assigneeSearch, setAssigneeSearch] = useState('');

    function handleOpenChange(nextOpen: boolean) {
        if (!nextOpen) {
            setAssigneeId(null);
            setAssigneeSearch('');
        }

        onOpenChange(nextOpen);
    }

    const query = assigneeSearch.trim().toLowerCase();
    const matchingMembers =
        query === ''
            ? members
            : members.filter(
                  (member) =>
                      member.name.toLowerCase().includes(query) ||
                      member.email.toLowerCase().includes(query),
              );

    const selectedMember =
        members.find((member) => member.id === assigneeId) ?? null;

    const visibleMembers =
        selectedMember && !matchingMembers.includes(selectedMember)
            ? [selectedMember, ...matchingMembers]
            : matchingMembers;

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

                                <input
                                    type="hidden"
                                    name="assigned_user_id"
                                    value={assigneeId ?? ''}
                                />

                                <Input
                                    id="create-task-assignee"
                                    type="search"
                                    placeholder="Search by name or email"
                                    value={assigneeSearch}
                                    onChange={(event) =>
                                        setAssigneeSearch(event.target.value)
                                    }
                                    aria-invalid={Boolean(
                                        errors.assigned_user_id,
                                    )}
                                />

                                <div
                                    role="radiogroup"
                                    aria-label="Assignee"
                                    className="max-h-48 space-y-1 overflow-y-auto"
                                >
                                    <button
                                        type="button"
                                        role="radio"
                                        aria-checked={assigneeId === null}
                                        onClick={() => setAssigneeId(null)}
                                        className={cn(
                                            OPTION_CLASSES,
                                            assigneeId === null && 'bg-muted',
                                        )}
                                    >
                                        <span className="text-sm font-medium">
                                            Unassigned
                                        </span>

                                        {assigneeId === null && (
                                            <Check className="size-4 shrink-0 text-muted-foreground" />
                                        )}
                                    </button>

                                    {visibleMembers.map((member) => (
                                        <button
                                            key={member.id}
                                            type="button"
                                            role="radio"
                                            aria-checked={
                                                assigneeId === member.id
                                            }
                                            onClick={() =>
                                                setAssigneeId(member.id)
                                            }
                                            className={cn(
                                                OPTION_CLASSES,
                                                assigneeId === member.id &&
                                                    'bg-muted',
                                            )}
                                        >
                                            <span className="flex min-w-0 items-center gap-3">
                                                <UserAvatar user={member} />
                                                <span className="min-w-0">
                                                    <span className="block truncate text-sm font-medium">
                                                        {member.name}
                                                    </span>
                                                    <span className="block truncate text-sm text-muted-foreground">
                                                        {member.email}
                                                    </span>
                                                </span>
                                            </span>

                                            {assigneeId === member.id && (
                                                <Check className="size-4 shrink-0 text-muted-foreground" />
                                            )}
                                        </button>
                                    ))}

                                    {visibleMembers.length === 0 && (
                                        <p className="py-4 text-center text-sm text-muted-foreground">
                                            {members.length === 0
                                                ? 'No members yet.'
                                                : 'No matching project members.'}
                                        </p>
                                    )}
                                </div>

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
