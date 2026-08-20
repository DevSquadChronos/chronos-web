import { router } from '@inertiajs/react';
import { Plus, X } from 'lucide-react';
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
import { update } from '@/routes/task-templates';
import type { TaskTemplate, TaskTemplateTask } from '@/types/task-templates';

type Props = {
    readonly open: boolean;
    readonly onOpenChange: (open: boolean) => void;
    readonly organization: { slug: string };
    readonly taskTemplate: TaskTemplate;
    readonly tasks: TaskTemplateTask[];
};

type TaskRow = {
    title: string;
    description: string;
};

type Errors = Record<string, string>;

type SubmittedTask = {
    task: TaskRow;
    originalIndex: number;
};

function remapTaskErrors(
    formErrors: Errors,
    submittedTasks: SubmittedTask[],
): Errors {
    const remapped: Errors = {};

    for (const [key, message] of Object.entries(formErrors)) {
        const match = /^tasks\.(\d+)\.(.+)$/.exec(key);
        const originalIndex = match
            ? submittedTasks[Number(match[1])]?.originalIndex
            : undefined;

        remapped[
            match && originalIndex !== undefined
                ? `tasks.${originalIndex}.${match[2]}`
                : key
        ] = message;
    }

    return remapped;
}

function toTaskRows(tasks: TaskTemplateTask[]): TaskRow[] {
    return tasks.length > 0
        ? tasks.map((task) => ({
              title: task.title,
              description: task.description ?? '',
          }))
        : [{ title: '', description: '' }];
}

export default function EditTaskTemplateDialog({
    open,
    onOpenChange,
    organization,
    taskTemplate,
    tasks,
}: Props) {
    const [name, setName] = useState(taskTemplate.name);
    const [description, setDescription] = useState(
        taskTemplate.description ?? '',
    );
    const [taskRows, setTaskRows] = useState<TaskRow[]>(toTaskRows(tasks));
    const [processing, setProcessing] = useState(false);
    const [errors, setErrors] = useState<Errors>({});

    function reset() {
        setName(taskTemplate.name);
        setDescription(taskTemplate.description ?? '');
        setTaskRows(toTaskRows(tasks));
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

    function updateTask(index: number, field: keyof TaskRow, value: string) {
        setTaskRows((current) =>
            current.map((task, taskIndex) =>
                taskIndex === index ? { ...task, [field]: value } : task,
            ),
        );
    }

    function addTask() {
        setTaskRows((current) => [...current, { title: '', description: '' }]);
    }

    function removeTask(index: number) {
        setTaskRows((current) =>
            current.filter((_, taskIndex) => taskIndex !== index),
        );
    }

    const hasValidTask = taskRows.some((task) => task.title.trim() !== '');
    const canSubmit = name.trim() !== '' && hasValidTask && !processing;

    function submit() {
        setProcessing(true);
        setErrors({});

        const submittedTasks: SubmittedTask[] = taskRows
            .map((task, originalIndex) => ({ task, originalIndex }))
            .filter(({ task }) => task.title.trim() !== '');

        router.put(
            update.url({
                organization: organization.slug,
                taskTemplate: taskTemplate.id,
            }),
            {
                name,
                description: description || null,
                tasks: submittedTasks.map(({ task }) => ({
                    title: task.title,
                    description: task.description || null,
                })),
            },
            {
                preserveScroll: true,
                onSuccess: () => onOpenChange(false),
                onError: (formErrors) =>
                    setErrors(
                        remapTaskErrors(formErrors as Errors, submittedTasks),
                    ),
                onFinish: () => setProcessing(false),
            },
        );
    }

    return (
        <Dialog open={open} onOpenChange={handleOpenChange}>
            <DialogContent>
                <DialogHeader>
                    <DialogTitle>Edit task template</DialogTitle>
                    <DialogDescription>
                        Changes only apply to future use of this template.
                    </DialogDescription>
                </DialogHeader>

                <div className="grid gap-6">
                    <div className="grid gap-2">
                        <Label htmlFor="edit-task-template-name">
                            Template name
                        </Label>
                        <Input
                            id="edit-task-template-name"
                            type="text"
                            required
                            autoFocus
                            value={name}
                            onChange={(event) => setName(event.target.value)}
                            aria-invalid={Boolean(errors.name)}
                        />
                        <InputError message={errors.name} />
                    </div>

                    <div className="grid gap-2">
                        <Label htmlFor="edit-task-template-description">
                            Description
                            <span className="font-normal text-muted-foreground">
                                Optional
                            </span>
                        </Label>
                        <Textarea
                            id="edit-task-template-description"
                            rows={3}
                            value={description}
                            onChange={(event) =>
                                setDescription(event.target.value)
                            }
                            className="h-28 resize-none"
                            aria-invalid={Boolean(errors.description)}
                        />
                        <InputError message={errors.description} />
                    </div>

                    <div className="border-t pt-3">
                        <Label>Tasks</Label>
                    </div>

                    <div className="grid max-h-80 gap-3 overflow-y-auto">
                        {taskRows.map((task, index) => (
                            <div
                                key={index}
                                className="grid gap-2 rounded-lg border p-3"
                            >
                                <div className="flex items-center gap-2">
                                    <Input
                                        type="text"
                                        value={task.title}
                                        onChange={(event) =>
                                            updateTask(
                                                index,
                                                'title',
                                                event.target.value,
                                            )
                                        }
                                        placeholder="Task title"
                                        aria-invalid={Boolean(
                                            errors[`tasks.${index}.title`],
                                        )}
                                        className="flex-1"
                                    />
                                    <Button
                                        type="button"
                                        variant="ghost"
                                        size="icon"
                                        onClick={() => removeTask(index)}
                                        disabled={taskRows.length === 1}
                                    >
                                        <X />
                                        <span className="sr-only">
                                            Remove task
                                        </span>
                                    </Button>
                                </div>
                                <Textarea
                                    rows={2}
                                    value={task.description}
                                    onChange={(event) =>
                                        updateTask(
                                            index,
                                            'description',
                                            event.target.value,
                                        )
                                    }
                                    className="h-18 resize-none"
                                    placeholder="Task description (optional)"
                                />
                                <InputError
                                    message={errors[`tasks.${index}.title`]}
                                />
                                <InputError
                                    message={
                                        errors[`tasks.${index}.description`]
                                    }
                                />
                            </div>
                        ))}

                        <Button
                            type="button"
                            variant="outline"
                            size="sm"
                            onClick={addTask}
                        >
                            <Plus />
                            Add task
                        </Button>
                        <InputError message={errors.tasks} />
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
                        disabled={!canSubmit}
                        onClick={submit}
                    >
                        {processing && <Spinner />}
                        Save changes
                    </Button>
                </DialogFooter>
            </DialogContent>
        </Dialog>
    );
}
