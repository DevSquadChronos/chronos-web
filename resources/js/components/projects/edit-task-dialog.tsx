import { router } from '@inertiajs/react';
import { Check } from 'lucide-react';
import { useState } from 'react';
import InputError from '@/components/input-error';
import { Button } from '@/components/ui/button';
import {
    Dialog,
    DialogContent,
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
import { update } from '@/routes/projects/tasks';
import type { ProjectMember } from '@/types/projects';
import type { ProjectTask } from '@/types/tasks';

const OPTION_CLASSES =
    'flex w-full items-center justify-between gap-3 rounded-lg px-2 py-2 text-left hover:bg-muted/60';

type Props = {
    readonly open: boolean;
    readonly onOpenChange: (open: boolean) => void;
    readonly organization: { slug: string };
    readonly project: { id: number };
    readonly task: ProjectTask;
    readonly members: ProjectMember[];
};

type Errors = Record<string, string>;

export default function EditTaskDialog({
    open,
    onOpenChange,
    organization,
    project,
    task,
    members,
}: Props) {
    const [title, setTitle] = useState(task.title);
    const [description, setDescription] = useState(task.description ?? '');
    const [assigneeId, setAssigneeId] = useState<number | null>(
        task.assignee?.id ?? null,
    );
    const [assigneeSearch, setAssigneeSearch] = useState('');
    const [processing, setProcessing] = useState(false);
    const [errors, setErrors] = useState<Errors>({});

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
        members.find((member) => member.id === assigneeId) ??
        (task.assignee && task.assignee.id === assigneeId
            ? {
                  id: task.assignee.id,
                  name: task.assignee.name,
                  email: 'No longer a project member',
                  avatar: task.assignee.avatar,
                  joinedAt: null,
              }
            : null);

    const visibleMembers =
        selectedMember && !matchingMembers.includes(selectedMember)
            ? [selectedMember, ...matchingMembers]
            : matchingMembers;

    function reset() {
        setTitle(task.title);
        setDescription(task.description ?? '');
        setAssigneeId(task.assignee?.id ?? null);
        setAssigneeSearch('');
        setErrors({});
    }

    function handleOpenChange(nextOpen: boolean) {
        if (!nextOpen) {
            if (processing) {
                return;
            }

            reset();
        }

        onOpenChange(nextOpen);
    }

    const canSubmit = title.trim() !== '' && !processing;

    function submit() {
        setProcessing(true);
        setErrors({});

        router.put(
            update.url({
                organization: organization.slug,
                project: project.id,
                task: task.id,
            }),
            {
                title,
                description: description || null,
                assigned_user_id: assigneeId,
            },
            {
                preserveScroll: true,
                onSuccess: () => onOpenChange(false),
                onError: (formErrors) => setErrors(formErrors as Errors),
                onFinish: () => setProcessing(false),
            },
        );
    }

    return (
        <Dialog open={open} onOpenChange={handleOpenChange}>
            <DialogContent>
                <DialogHeader>
                    <DialogTitle>Edit task</DialogTitle>
                </DialogHeader>

                <div className="grid gap-6">
                    <div className="grid gap-2">
                        <Label htmlFor="edit-task-title">Title</Label>
                        <Input
                            id="edit-task-title"
                            type="text"
                            required
                            autoFocus
                            value={title}
                            onChange={(event) => setTitle(event.target.value)}
                            aria-invalid={Boolean(errors.title)}
                        />
                        <InputError message={errors.title} />
                    </div>

                    <div className="grid gap-2">
                        <Label htmlFor="edit-task-description">
                            Description
                            <span className="font-normal text-muted-foreground">
                                Optional
                            </span>
                        </Label>
                        <Textarea
                            id="edit-task-description"
                            rows={3}
                            value={description}
                            onChange={(event) =>
                                setDescription(event.target.value)
                            }
                            className="h-24 resize-none"
                            aria-invalid={Boolean(errors.description)}
                        />
                        <InputError message={errors.description} />
                    </div>

                    <div className="grid gap-2">
                        <Label htmlFor="edit-task-assignee">
                            Assignee
                            <span className="font-normal text-muted-foreground">
                                Optional
                            </span>
                        </Label>

                        <Input
                            id="edit-task-assignee"
                            type="search"
                            placeholder="Search by name or email"
                            value={assigneeSearch}
                            onChange={(event) =>
                                setAssigneeSearch(event.target.value)
                            }
                            aria-invalid={Boolean(errors.assigned_user_id)}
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
                                    aria-checked={assigneeId === member.id}
                                    onClick={() => setAssigneeId(member.id)}
                                    className={cn(
                                        OPTION_CLASSES,
                                        assigneeId === member.id && 'bg-muted',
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
                </div>

                <DialogFooter>
                    <Button
                        type="button"
                        variant="outline"
                        disabled={processing}
                        onClick={() => handleOpenChange(false)}
                    >
                        Cancel
                    </Button>
                    <Button
                        type="button"
                        onClick={submit}
                        disabled={!canSubmit}
                    >
                        {processing && <Spinner />}
                        Save changes
                    </Button>
                </DialogFooter>
            </DialogContent>
        </Dialog>
    );
}
