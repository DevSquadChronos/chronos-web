import { router } from '@inertiajs/react';
import { X } from 'lucide-react';
import { useEffect, useState } from 'react';
import { useTranslation } from 'react-i18next';
import InputError from '@/components/input-error';
import TruncatedText from '@/components/truncated-text';
import { Button } from '@/components/ui/button';
import { Input } from '@/components/ui/input';
import { Label } from '@/components/ui/label';
import {
    Select,
    SelectContent,
    SelectItem,
    SelectTrigger,
    SelectValue,
} from '@/components/ui/select';
import { SheetBody, SheetFooter } from '@/components/ui/sheet';
import { Spinner } from '@/components/ui/spinner';
import { Textarea } from '@/components/ui/textarea';
import { nextRowId } from '@/lib/row-id';
import { storeFromTemplate } from '@/routes/projects/tasks';
import {
    edit as editTaskTemplate,
    options as taskTemplateOptions,
} from '@/routes/task-templates';
import type { TaskTemplate } from '@/types/task-templates';

type Props = {
    readonly onOpenChange: (open: boolean) => void;
    readonly organization: { slug: string };
    readonly project: { id: number };
};

type TaskRow = {
    id: string;
    title: string;
    description: string;
};

type Errors = Record<string, string>;

type LoadError = 'templates' | 'tasks';

type TemplateDetail = {
    tasks: { title: string; description: string | null }[];
};

export default function TemplateTaskTab({
    onOpenChange,
    organization,
    project,
}: Props) {
    const { t } = useTranslation();
    const [templates, setTemplates] = useState<TaskTemplate[]>([]);
    const [loadingTemplates, setLoadingTemplates] = useState(true);
    const [selectedTemplateId, setSelectedTemplateId] = useState('');
    const [loadingTasks, setLoadingTasks] = useState(false);
    const [taskRows, setTaskRows] = useState<TaskRow[]>([]);
    const [processing, setProcessing] = useState(false);
    const [errors, setErrors] = useState<Errors>({});
    const [loadError, setLoadError] = useState<LoadError | null>(null);
    const selectedTemplate = templates.find(
        (template) => String(template.id) === selectedTemplateId,
    );

    useEffect(() => {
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
                setLoadError('templates');
            })
            .finally(() => setLoadingTemplates(false));
    }, [organization.slug]);

    function selectTemplate(templateId: string) {
        setSelectedTemplateId(templateId);
        setTaskRows([]);
        setErrors({});
        setLoadError(null);
        setLoadingTasks(true);

        fetch(
            editTaskTemplate.url({
                organization: organization.slug,
                taskTemplate: Number(templateId),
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
                        id: nextRowId(),
                        title: task.title,
                        description: task.description ?? '',
                    })),
                ),
            )
            .catch(() => {
                setTaskRows([]);
                setLoadError('tasks');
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

    const canSubmit = taskRows.length > 0 && !processing && !loadingTasks;

    function submit() {
        setProcessing(true);
        setErrors({});

        router.post(
            storeFromTemplate.url({
                organization: organization.slug,
                project: project.id,
            }),
            {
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

    const loadErrorKeys = {
        templates: 'Could not load task templates. Please try again.',
        tasks: "Could not load this template's tasks. Please try again.",
    } as const;
    const loadErrorMessage =
        loadError === 'templates' || loadError === 'tasks'
            ? t(loadErrorKeys[loadError])
            : undefined;

    return (
        <div className="flex h-full flex-col">
            <SheetBody>
                <p className="text-sm text-muted-foreground">
                    {t(
                        'Pick a template to pre-fill tasks for this project. Edit or remove any before creating them.',
                    )}
                </p>

                <div className="grid gap-2">
                    <Label htmlFor="apply-template-select">
                        {t('Template')}
                    </Label>
                    <Select
                        value={selectedTemplateId}
                        onValueChange={selectTemplate}
                        disabled={loadingTemplates}
                    >
                        <SelectTrigger
                            id="apply-template-select"
                            title={selectedTemplate?.name}
                            className="w-full *:data-[slot=select-value]:min-w-0 *:data-[slot=select-value]:flex-1"
                        >
                            <SelectValue
                                placeholder={
                                    loadingTemplates
                                        ? t('Loading templates…')
                                        : t('Select a template')
                                }
                            >
                                {selectedTemplate && (
                                    <>
                                        <span className="min-w-0 truncate">
                                            {selectedTemplate.name}
                                        </span>
                                        <span className="ml-auto shrink-0 text-xs text-muted-foreground">
                                            {t('{{count}} tasks', {
                                                count: selectedTemplate.taskCount,
                                            })}
                                        </span>
                                    </>
                                )}
                            </SelectValue>
                        </SelectTrigger>
                        <SelectContent
                            position="popper"
                            className="w-(--radix-select-trigger-width)"
                        >
                            {templates.map((template) => (
                                <SelectItem
                                    key={template.id}
                                    value={String(template.id)}
                                    textValue={t('{{name}} ({{count}} tasks)', {
                                        name: template.name,
                                        count: template.taskCount,
                                    })}
                                    className="*:[span]:last:w-full"
                                >
                                    <TruncatedText
                                        text={template.name}
                                        className="line-clamp-2 min-w-0 break-words"
                                    />
                                    <span className="ml-auto shrink-0 text-xs text-muted-foreground">
                                        {t('{{count}} tasks', {
                                            count: template.taskCount,
                                        })}
                                    </span>
                                </SelectItem>
                            ))}
                        </SelectContent>
                    </Select>
                </div>

                <InputError message={loadErrorMessage} />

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
                            {t('This template has no tasks.')}
                        </p>
                    )}

                {!loadingTasks && taskRows.length > 0 && (
                    <div className="grid max-h-80 gap-3 overflow-y-auto">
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
                                        placeholder={t('Task title')}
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
                                            {t('Remove task')}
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
                                        'Task description (optional)',
                                    )}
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
            </SheetBody>

            <SheetFooter>
                <Button
                    type="button"
                    variant="outline-neutral"
                    disabled={processing}
                    onClick={() => onOpenChange(false)}
                >
                    {t('Cancel')}
                </Button>
                <Button type="button" disabled={!canSubmit} onClick={submit}>
                    {processing && <Spinner />}
                    {t('Create tasks')}
                </Button>
            </SheetFooter>
        </div>
    );
}
