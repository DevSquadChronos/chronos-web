import { router } from '@inertiajs/react';
import { X } from 'lucide-react';
import { useEffect, useState } from 'react';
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
import { storeFromTemplate } from '@/routes/projects/tasks';
import {
    edit as editTaskTemplate,
    options as taskTemplateOptions,
} from '@/routes/task-templates';
import type { TaskTemplate } from '@/types/task-templates';

type Props = {
    readonly open: boolean;
    readonly onOpenChange: (open: boolean) => void;
    readonly organization: { slug: string };
    readonly project: { id: number };
};

type TaskRow = {
    title: string;
    description: string;
};

type Errors = Record<string, string>;

type TemplateDetail = {
    tasks: { title: string; description: string | null }[];
};

export default function ApplyTaskTemplateDialog({
    open,
    onOpenChange,
    organization,
    project,
}: Props) {
    const [templates, setTemplates] = useState<TaskTemplate[]>([]);
    const [loadingTemplates, setLoadingTemplates] = useState(false);
    const [selectedTemplateId, setSelectedTemplateId] = useState('');
    const [loadingTasks, setLoadingTasks] = useState(false);
    const [taskRows, setTaskRows] = useState<TaskRow[]>([]);
    const [processing, setProcessing] = useState(false);
    const [errors, setErrors] = useState<Errors>({});
    const [loadError, setLoadError] = useState<string | null>(null);

    const [prevOpen, setPrevOpen] = useState(open);

    if (open !== prevOpen) {
        setPrevOpen(open);

        if (open) {
            setSelectedTemplateId('');
            setTaskRows([]);
            setErrors({});
            setLoadError(null);
            setLoadingTemplates(true);
        }
    }

    useEffect(() => {
        if (!open) {
            return;
        }

        fetch(taskTemplateOptions.url({ organization: organization.slug }), {
            headers: { Accept: 'application/json' },
        })
            .then((response) => {
                if (!response.ok) {
                    throw new Error(
                        `Failed to load templates (${response.status})`,
                    );
                }

                return response.json() as Promise<TaskTemplate[]>;
            })
            .then(setTemplates)
            .catch(() => {
                setTemplates([]);
                setLoadError(
                    'Could not load task templates. Please try again.',
                );
            })
            .finally(() => setLoadingTemplates(false));
    }, [open, organization.slug]);

    function handleOpenChange(nextOpen: boolean) {
        if (!nextOpen && processing) {
            return;
        }

        onOpenChange(nextOpen);
    }

    function selectTemplate(templateId: string) {
        setSelectedTemplateId(templateId);
        setTaskRows([]);
        setErrors({});
        setLoadError(null);
        setLoadingTasks(true);

        fetch(
            editTaskTemplate.url({
                organization: organization.slug,
                taskTemplate: templateId,
            }),
            { headers: { Accept: 'application/json' } },
        )
            .then((response) => {
                if (!response.ok) {
                    throw new Error(
                        `Failed to load template (${response.status})`,
                    );
                }

                return response.json() as Promise<TemplateDetail>;
            })
            .then((data) =>
                setTaskRows(
                    data.tasks.map((task) => ({
                        title: task.title,
                        description: task.description ?? '',
                    })),
                ),
            )
            .catch(() => {
                setTaskRows([]);
                setLoadError(
                    "Could not load this template's tasks. Please try again.",
                );
            })
            .finally(() => setLoadingTasks(false));
    }

    function updateTask(index: number, field: keyof TaskRow, value: string) {
        setTaskRows((current) =>
            current.map((task, taskIndex) =>
                taskIndex === index ? { ...task, [field]: value } : task,
            ),
        );
    }

    function removeTask(index: number) {
        setTaskRows((current) =>
            current.filter((_, taskIndex) => taskIndex !== index),
        );
    }

    const hasValidTask = taskRows.some((task) => task.title.trim() !== '');
    const canSubmit = hasValidTask && !processing && !loadingTasks;

    function submit() {
        setProcessing(true);
        setErrors({});

        const submittedTasks = taskRows.filter(
            (task) => task.title.trim() !== '',
        );

        router.post(
            storeFromTemplate.url({
                organization: organization.slug,
                project: project.id,
            }),
            {
                tasks: submittedTasks.map((task) => ({
                    title: task.title,
                    description: task.description || null,
                })),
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
                    <DialogTitle>Use a task template</DialogTitle>
                    <DialogDescription>
                        Pick a template to pre-fill tasks for this project. Edit
                        or remove any before creating them.
                    </DialogDescription>
                </DialogHeader>

                <div className="grid gap-6">
                    <div className="grid gap-2">
                        <Label htmlFor="apply-template-select">Template</Label>
                        <Select
                            value={selectedTemplateId}
                            onValueChange={selectTemplate}
                            disabled={loadingTemplates}
                        >
                            <SelectTrigger
                                id="apply-template-select"
                                className="w-full"
                            >
                                <SelectValue
                                    placeholder={
                                        loadingTemplates
                                            ? 'Loading templates…'
                                            : 'Select a template'
                                    }
                                />
                            </SelectTrigger>
                            <SelectContent>
                                {templates.map((template) => (
                                    <SelectItem
                                        key={template.id}
                                        value={String(template.id)}
                                    >
                                        {template.name} ({template.taskCount}{' '}
                                        task
                                        {template.taskCount === 1 ? '' : 's'})
                                    </SelectItem>
                                ))}
                            </SelectContent>
                        </Select>
                    </div>

                    <InputError message={loadError ?? undefined} />

                    {loadingTasks && (
                        <div className="flex items-center justify-center py-6">
                            <Spinner />
                        </div>
                    )}

                    {!loadingTasks &&
                        !loadError &&
                        selectedTemplateId &&
                        taskRows.length === 0 && (
                            <p className="text-sm text-muted-foreground">
                                This template has no tasks.
                            </p>
                        )}

                    {!loadingTasks && taskRows.length > 0 && (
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
                                        message={
                                            errors[`tasks.${index}.description`]
                                        }
                                    />
                                    <InputError
                                        message={errors[`tasks.${index}.title`]}
                                    />
                                </div>
                            ))}
                        </div>
                    )}

                    <InputError message={errors.tasks} />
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
                        Create tasks
                    </Button>
                </DialogFooter>
            </DialogContent>
        </Dialog>
    );
}
