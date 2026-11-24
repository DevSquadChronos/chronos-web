import { router } from '@inertiajs/react';
import { Plus, X } from 'lucide-react';
import { useState } from 'react';
import { useTranslation } from 'react-i18next';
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
import { nextRowId } from '@/lib/row-id';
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
    id: string;
    title: string;
    description: string;
};

type Errors = Record<string, string>;

function emptyRow(): TaskRow {
    return { id: nextRowId(), title: '', description: '' };
}

function toTaskRows(tasks: TaskTemplateTask[]): TaskRow[] {
    return tasks.length > 0
        ? tasks.map((task) => ({
              id: nextRowId(),
              title: task.title,
              description: task.description ?? '',
          }))
        : [emptyRow()];
}

export default function EditTaskTemplateSheet({
    open,
    onOpenChange,
    organization,
    taskTemplate,
    tasks,
}: Props) {
    const { t } = useTranslation();
    const [name, setName] = useState(taskTemplate.name);
    const [description, setDescription] = useState(
        taskTemplate.description ?? '',
    );
    const [taskRows, setTaskRows] = useState<TaskRow[]>(() =>
        toTaskRows(tasks),
    );
    const [processing, setProcessing] = useState(false);
    const [errors, setErrors] = useState<Errors>({});
    const [nameError, setNameError] = useState<string | undefined>(undefined);

    function reset() {
        setName(taskTemplate.name);
        setDescription(taskTemplate.description ?? '');
        setTaskRows(toTaskRows(tasks));
        setErrors({});
        setNameError(undefined);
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
        setTaskRows((current) => [...current, emptyRow()]);
    }

    function removeTask(index: number) {
        setTaskRows((current) =>
            current.filter((_, taskIndex) => taskIndex !== index),
        );
    }

    const canSubmit = name.trim() !== '' && !processing;

    function submit() {
        setProcessing(true);
        setErrors({});

        router.put(
            update.url({
                organization: organization.slug,
                taskTemplate: taskTemplate.id,
            }),
            {
                name,
                description: description || null,
                tasks: taskRows.map((task) => ({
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
        <Sheet open={open} onOpenChange={handleOpenChange}>
            <SheetContent className="flex w-full flex-col gap-0 p-0 sm:max-w-md">
                <SheetHeader className="p-6">
                    <SheetTitle>{t('taskTemplates.edit.title')}</SheetTitle>
                    <SheetDescription>
                        {t('taskTemplates.edit.description')}
                    </SheetDescription>
                </SheetHeader>

                <SheetBody>
                    <div className="grid gap-2">
                        <Label htmlFor="edit-task-template-name">
                            {t('taskTemplates.form.name')}
                        </Label>
                        <Input
                            id="edit-task-template-name"
                            maxLength={255}
                            type="text"
                            required
                            autoFocus
                            value={name}
                            onChange={(event) => {
                                setName(event.target.value);

                                if (nameError) {
                                    setNameError(undefined);
                                }
                            }}
                            onBlur={() => {
                                if (!name.trim()) {
                                    setNameError(
                                        t('taskTemplates.form.nameRequired'),
                                    );
                                }
                            }}
                            aria-invalid={Boolean(nameError ?? errors.name)}
                        />
                        <InputError message={nameError ?? errors.name} />
                    </div>

                    <div className="grid gap-2">
                        <Label htmlFor="edit-task-template-description">
                            {t('taskTemplates.form.description')}
                            <span className="font-normal text-muted-foreground">
                                {t('taskTemplates.form.optional')}
                            </span>
                        </Label>
                        <Textarea
                            id="edit-task-template-description"
                            maxLength={1000}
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
                        <Label>{t('taskTemplates.sections.tasks')}</Label>
                    </div>

                    <div className="grid gap-3">
                        {taskRows.map((task, index) => (
                            <div
                                key={task.id}
                                className="grid gap-2 rounded-lg border p-3"
                            >
                                <div className="flex items-center gap-2">
                                    <Input
                                        type="text"
                                        value={task.title}
                                        maxLength={255}
                                        onChange={(event) =>
                                            updateTask(
                                                index,
                                                'title',
                                                event.target.value,
                                            )
                                        }
                                        placeholder={t(
                                            'taskTemplates.form.taskTitlePlaceholder',
                                        )}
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
                                            {t('taskTemplates.form.removeTask')}
                                        </span>
                                    </Button>
                                </div>
                                <Textarea
                                    rows={2}
                                    value={task.description}
                                    maxLength={1000}
                                    onChange={(event) =>
                                        updateTask(
                                            index,
                                            'description',
                                            event.target.value,
                                        )
                                    }
                                    className="h-18 resize-none"
                                    placeholder={t(
                                        'taskTemplates.form.taskDescriptionPlaceholder',
                                    )}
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
                            {t('taskTemplates.form.addTask')}
                        </Button>
                        <InputError message={errors.tasks} />
                    </div>
                </SheetBody>

                <SheetFooter>
                    <Button
                        type="button"
                        variant="outline-neutral"
                        disabled={processing}
                        onClick={() => handleOpenChange(false)}
                    >
                        {t('common.cancel')}
                    </Button>
                    <Button
                        type="button"
                        disabled={!canSubmit}
                        onClick={submit}
                    >
                        {processing && <Spinner />}
                        {t('taskTemplates.form.saveChanges')}
                    </Button>
                </SheetFooter>
            </SheetContent>
        </Sheet>
    );
}
