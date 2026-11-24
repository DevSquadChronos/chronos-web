import { router } from '@inertiajs/react';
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
    SheetFooter,
    SheetHeader,
    SheetTitle,
} from '@/components/ui/sheet';
import { Spinner } from '@/components/ui/spinner';
import { Textarea } from '@/components/ui/textarea';
import { update } from '@/routes/projects/tasks';
import type { ProjectTask } from '@/types/tasks';

type Props = {
    readonly open: boolean;
    readonly onOpenChange: (open: boolean) => void;
    readonly organization: { slug: string };
    readonly project: { id: number };
    readonly task: ProjectTask;
};

type Errors = Record<string, string>;

export default function EditTaskSheet({
    open,
    onOpenChange,
    organization,
    project,
    task,
}: Props) {
    const { t } = useTranslation();
    const [title, setTitle] = useState(task.title);
    const [description, setDescription] = useState(task.description ?? '');
    const [processing, setProcessing] = useState(false);
    const [errors, setErrors] = useState<Errors>({});

    function reset() {
        setTitle(task.title);
        setDescription(task.description ?? '');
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
                    <SheetTitle>{t('projects.editTask.title')}</SheetTitle>
                </SheetHeader>

                <SheetBody>
                    <div className="grid gap-2">
                        <Label htmlFor="edit-task-title">
                            {t('projects.form.title')}
                        </Label>
                        <Input
                            id="edit-task-title"
                            maxLength={255}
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
                            {t('projects.form.description')}
                            <span className="font-normal text-muted-foreground">
                                {t('projects.form.optional')}
                            </span>
                        </Label>
                        <Textarea
                            id="edit-task-description"
                            maxLength={1000}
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
                        onClick={submit}
                        disabled={!canSubmit}
                    >
                        {processing && <Spinner />}
                        {t('projects.form.saveChanges')}
                    </Button>
                </SheetFooter>
            </SheetContent>
        </Sheet>
    );
}
