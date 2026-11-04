import { router } from '@inertiajs/react';
import { useMemo, useState } from 'react';
import InputError from '@/components/input-error';
import { Button } from '@/components/ui/button';
import type { ComboboxGroup, ComboboxOption } from '@/components/ui/combobox';
import { Input } from '@/components/ui/input';
import { Label } from '@/components/ui/label';
import { MultiCombobox } from '@/components/ui/multi-combobox';
import {
    Sheet,
    SheetBody,
    SheetContent,
    SheetFooter,
    SheetHeader,
    SheetTitle,
} from '@/components/ui/sheet';
import { Spinner } from '@/components/ui/spinner';
import { Textarea } from '@/components/ui/textarea';
import UserAvatar from '@/components/user-avatar';
import { update } from '@/routes/projects/tasks';
import type { ProjectMember } from '@/types/projects';
import type { ProjectTask } from '@/types/tasks';

type Props = {
    readonly open: boolean;
    readonly onOpenChange: (open: boolean) => void;
    readonly organization: { slug: string };
    readonly project: { id: number };
    readonly task: ProjectTask;
    readonly members: ProjectMember[];
};

type Errors = Record<string, string>;

export default function EditTaskSheet({
    open,
    onOpenChange,
    organization,
    project,
    task,
    members,
}: Props) {
    const [title, setTitle] = useState(task.title);
    const [description, setDescription] = useState(task.description ?? '');
    const [assigneeIds, setAssigneeIds] = useState<number[]>(
        task.assignees.map((assignee) => assignee.id),
    );
    const [processing, setProcessing] = useState(false);
    const [errors, setErrors] = useState<Errors>({});

    const assigneeGroups: ComboboxGroup[] = useMemo(() => {
        const toOption = (member: {
            id: number;
            name: string;
            avatar: string | null;
        }): ComboboxOption => ({
            value: String(member.id),
            label: member.name,
            icon: <UserAvatar user={member} size="sm" />,
        });

        const staleMembers = task.assignees.filter(
            (assignee) => !members.some((member) => member.id === assignee.id),
        );

        return [
            { heading: 'Project members', options: members.map(toOption) },
            ...(staleMembers.length > 0
                ? [
                      {
                          heading: 'No longer a member',
                          options: staleMembers.map(toOption),
                      },
                  ]
                : []),
        ];
    }, [members, task.assignees]);

    function reset() {
        setTitle(task.title);
        setDescription(task.description ?? '');
        setAssigneeIds(task.assignees.map((assignee) => assignee.id));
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
                assignee_ids: assigneeIds,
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
        <Sheet open={open} onOpenChange={handleOpenChange}>
            <SheetContent className="flex w-full flex-col gap-0 p-0 sm:max-w-md">
                <SheetHeader className="p-6">
                    <SheetTitle>Edit task</SheetTitle>
                </SheetHeader>

                <SheetBody>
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
                        <Label>
                            Assignees
                            <span className="font-normal text-muted-foreground">
                                Optional
                            </span>
                        </Label>
                        <MultiCombobox
                            label="Assignees"
                            allLabel="Unassigned"
                            value={assigneeIds.map(String)}
                            groups={assigneeGroups}
                            onChange={(values) =>
                                setAssigneeIds(values.map(Number))
                            }
                            className="w-full sm:w-full"
                        />
                        <InputError message={errors.assignee_ids} />
                    </div>

                    {task.storyPoints !== null && (
                        <div className="grid gap-2">
                            <Label>Story points</Label>
                            <p className="text-sm text-muted-foreground">
                                {task.storyPoints} — synced from Jira, not
                                editable here.
                            </p>
                        </div>
                    )}
                </SheetBody>

                <SheetFooter>
                    <Button
                        type="button"
                        variant="outline-neutral"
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
                </SheetFooter>
            </SheetContent>
        </Sheet>
    );
}
