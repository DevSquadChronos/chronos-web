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
import { store } from '@/routes/task-templates';

type Props = {
    readonly open: boolean;
    readonly onOpenChange: (open: boolean) => void;
    readonly organization: { slug: string };
};

type TaskRow = {
    id: string;
    title: string;
    description: string;
};

function emptyRow(): TaskRow {
    return { id: nextRowId(), title: '', description: '' };
}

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

export default function CreateTaskTemplateSheet({
    open,
    onOpenChange,
    organization,
}: Props) {
    const { t } = useTranslation();
    const [name, setName] = useState('');
    const [description, setDescription] = useState('');
    const [tasks, setTasks] = useState<TaskRow[]>(() => [emptyRow()]);
    const [processing, setProcessing] = useState(false);
    const [errors, setErrors] = useState<Errors>({});
    const [nameError, setNameError] = useState<string | undefined>(undefined);

    function reset() {
        setName('');
        setDescription('');
        setTasks([emptyRow()]);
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
        setTasks((current) =>
            current.map((task, taskIndex) =>
                taskIndex === index ? { ...task, [field]: value } : task,
            ),
        );
    }

    function addTask() {
        setTasks((current) => [...current, emptyRow()]);
    }

    function removeTask(index: number) {
        setTasks((current) =>
            current.filter((_, taskIndex) => taskIndex !== index),
        );
    }

    const hasValidTask = tasks.some((task) => task.title.trim() !== '');
    const canSubmit = name.trim() !== '' && hasValidTask && !processing;

    function submit() {
        setProcessing(true);
        setErrors({});

        const submittedTasks: SubmittedTask[] = tasks
            .map((task, originalIndex) => ({ task, originalIndex }))
            .filter(({ task }) => task.title.trim() !== '');

        router.post(
            store.url({ organization: organization.slug }),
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
                onSuccess: () => {
                    reset();
                    onOpenChange(false);
                },
                onError: (formErrors) =>
                    setErrors(
                        remapTaskErrors(formErrors as Errors, submittedTasks),
                    ),
                onFinish: () => setProcessing(false),
            },
        );
    }

    return (
        <Sheet open={open} onOpenChange={handleOpenChange}>
            <SheetContent className="flex w-full flex-col gap-0 p-0 sm:max-w-md">
                <SheetHeader className="p-6">
                    <SheetTitle>{t('taskTemplates.create.title')}</SheetTitle>
                    <SheetDescription>
                        {t('taskTemplates.create.description')}
                    </SheetDescription>
                </SheetHeader>

                <SheetBody>
                    <div className="grid gap-2">
                        <Label htmlFor="create-task-template-name">
                            {t('taskTemplates.form.name')}
                        </Label>
                        <Input
                            id="create-task-template-name"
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
                            placeholder={t(
                                'taskTemplates.form.namePlaceholder',
                            )}
                            aria-invalid={Boolean(nameError ?? errors.name)}
                        />
                        <InputError message={nameError ?? errors.name} />
                    </div>

                    <div className="grid gap-2">
                        <Label htmlFor="create-task-template-description">
                            {t('taskTemplates.form.description')}
                            <span className="font-normal text-muted-foreground">
                                {t('taskTemplates.form.optional')}
                            </span>
                        </Label>
                        <Textarea
                            id="create-task-template-description"
                            maxLength={1000}
                            rows={3}
                            value={description}
                            onChange={(event) =>
                                setDescription(event.target.value)
                            }
                            className="h-28 resize-none"
                            placeholder={t(
                                'taskTemplates.form.descriptionPlaceholder',
                            )}
                            aria-invalid={Boolean(errors.description)}
                        />
                        <InputError message={errors.description} />
                    </div>

                    <div className="border-t pt-3">
                        <Label>{t('taskTemplates.sections.tasks')}</Label>
                    </div>

                    <div className="grid gap-3">
                        {tasks.map((task, index) => (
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
                                        disabled={tasks.length === 1}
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
                        {t('taskTemplates.create.submit')}
                    </Button>
                </SheetFooter>
            </SheetContent>
        </Sheet>
    );
}
