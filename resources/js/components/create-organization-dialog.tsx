import { Form } from '@inertiajs/react';
import { useTranslation } from 'react-i18next';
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
import { store } from '@/routes/organizations';

type Props = {
    open: boolean;
    onOpenChange: (open: boolean) => void;
};

export default function CreateOrganizationDialog({
    open,
    onOpenChange,
}: Readonly<Props>) {
    const { t } = useTranslation();

    return (
        <Dialog open={open} onOpenChange={onOpenChange}>
            <DialogContent>
                <DialogHeader>
                    <DialogTitle>{t('Create organization')}</DialogTitle>
                    <DialogDescription>
                        {t(
                            'Give your new organization a name. You can change it later in settings.',
                        )}
                    </DialogDescription>
                </DialogHeader>

                <Form
                    {...store.form()}
                    resetOnSuccess
                    disableWhileProcessing
                    onSuccess={() => onOpenChange(false)}
                    className="grid gap-6"
                >
                    {({ processing, errors }) => (
                        <>
                            <div className="grid gap-2">
                                <Label htmlFor="create-organization-name">
                                    {t('Organization name')}
                                </Label>
                                <Input
                                    id="create-organization-name"
                                    type="text"
                                    required
                                    minLength={2}
                                    maxLength={60}
                                    autoFocus
                                    name="name"
                                    placeholder={t('Acme Inc')}
                                />
                                <InputError message={errors.name} />
                            </div>

                            <DialogFooter>
                                <Button type="submit">
                                    {processing && <Spinner />}
                                    {t('Create organization')}
                                </Button>
                            </DialogFooter>
                        </>
                    )}
                </Form>
            </DialogContent>
        </Dialog>
    );
}
