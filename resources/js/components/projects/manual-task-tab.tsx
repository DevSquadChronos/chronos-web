import { Form } from '@inertiajs/react';
import { useTranslation } from 'react-i18next';
import InputError from '@/components/input-error';
import { Button } from '@/components/ui/button';
import { Input } from '@/components/ui/input';
import { Label } from '@/components/ui/label';
import { SheetBody, SheetFooter } from '@/components/ui/sheet';
import { Spinner } from '@/components/ui/spinner';
import { Textarea } from '@/components/ui/textarea';
import { store } from '@/routes/projects/tasks';

type Props = {
    readonly onOpenChange: (open: boolean) => void;
    readonly organization: { slug: string };
    readonly project: { id: number };
};

export default function ManualTaskTab({
    onOpenChange,
    organization,
    project,
}: Props) {
    const { t } = useTranslation();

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
                    <SheetBody>
                        <p className="text-sm text-muted-foreground">
                            {t(
                                'Describe the work your team will track time against.',
                            )}
                        </p>

                        <div className="grid gap-2">
                            <Label htmlFor="create-task-title">
                                {t('Title')}
                            </Label>
                            <Input
                                id="create-task-title"
                                maxLength={255}
                                type="text"
                                required
                                autoFocus
                                name="title"
                                placeholder={t('Design the landing page')}
                                aria-invalid={Boolean(errors.title)}
                            />
                            <InputError message={errors.title} />
                        </div>

                        <div className="grid gap-2">
                            <Label htmlFor="create-task-description">
                                {t('Description')}
                                <span className="font-normal text-muted-foreground">
                                    {t('Optional')}
                                </span>
                            </Label>
                            <Textarea
                                id="create-task-description"
                                maxLength={1000}
                                name="description"
                                rows={3}
                                placeholder={t('What needs to be done?')}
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
                            onClick={() => onOpenChange(false)}
                        >
                            {t('Cancel')}
                        </Button>
                        <Button type="submit">
                            {processing && <Spinner />}
                            {t('Add task')}
                        </Button>
                    </SheetFooter>
                </>
            )}
        </Form>
    );
}
