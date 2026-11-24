import { Form } from '@inertiajs/react';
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
import { store } from '@/routes/projects';

type Props = {
    readonly open: boolean;
    readonly onOpenChange: (open: boolean) => void;
    readonly organization: { slug: string };
};

export default function CreateProjectSheet({
    open,
    onOpenChange,
    organization,
}: Props) {
    const { t } = useTranslation();

    return (
        <Sheet open={open} onOpenChange={onOpenChange}>
            <SheetContent className="flex w-full flex-col gap-0 p-0 sm:max-w-md">
                <SheetHeader className="p-6">
                    <SheetTitle>{t('projects.newProject')}</SheetTitle>
                    <SheetDescription>
                        {t('projects.create.description')}
                    </SheetDescription>
                </SheetHeader>

                <Form
                    {...store.form({ organization: organization.slug })}
                    resetOnSuccess
                    disableWhileProcessing
                    onSuccess={() => onOpenChange(false)}
                    className="flex min-h-0 flex-1 flex-col"
                >
                    {({ processing, errors }) => (
                        <>
                            <SheetBody>
                                <div className="grid gap-2">
                                    <Label htmlFor="create-project-name">
                                        {t('projects.form.name')}
                                    </Label>
                                    <Input
                                        id="create-project-name"
                                        maxLength={255}
                                        type="text"
                                        required
                                        autoFocus
                                        name="name"
                                        placeholder={t(
                                            'projects.form.namePlaceholder',
                                        )}
                                        aria-invalid={Boolean(errors.name)}
                                    />
                                    <InputError message={errors.name} />
                                </div>

                                <div className="grid gap-2">
                                    <Label htmlFor="create-project-description">
                                        {t('projects.form.description')}
                                        <span className="font-normal text-muted-foreground">
                                            {t('projects.form.optional')}
                                        </span>
                                    </Label>
                                    <Textarea
                                        id="create-project-description"
                                        maxLength={1000}
                                        name="description"
                                        rows={5}
                                        className="field-sizing-fixed h-32 resize-none"
                                        placeholder={t(
                                            'projects.form.descriptionPlaceholder',
                                        )}
                                        aria-invalid={Boolean(
                                            errors.description,
                                        )}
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
                                    {t('common.cancel')}
                                </Button>
                                <Button type="submit">
                                    {processing && <Spinner />}
                                    {t('projects.create.submit')}
                                </Button>
                            </SheetFooter>
                        </>
                    )}
                </Form>
            </SheetContent>
        </Sheet>
    );
}
