import { Form, Head } from '@inertiajs/react';
import { useTranslation } from 'react-i18next';
import InputError from '@/components/input-error';
import { Button } from '@/components/ui/button';
import { Input } from '@/components/ui/input';
import { Label } from '@/components/ui/label';
import { Spinner } from '@/components/ui/spinner';
import { store } from '@/routes/onboarding/organization';

export default function OnboardingOrganization() {
    const { t } = useTranslation();

    return (
        <>
            <Head title={t('onboarding.organization.headTitle')} />

            <Form
                {...store.form()}
                disableWhileProcessing
                className="flex flex-col gap-6"
            >
                {({ processing, errors }) => (
                    <>
                        <div className="grid gap-2">
                            <Label htmlFor="name">
                                {t('onboarding.organization.nameLabel')}
                            </Label>
                            <Input
                                id="name"
                                type="text"
                                required
                                minLength={2}
                                maxLength={60}
                                autoFocus
                                name="name"
                                placeholder={t(
                                    'onboarding.organization.namePlaceholder',
                                )}
                            />
                            <InputError message={errors.name} />
                        </div>

                        <Button type="submit" size="lg" display="block">
                            {processing && <Spinner />}
                            {t('onboarding.organization.continue')}
                        </Button>
                    </>
                )}
            </Form>
        </>
    );
}

OnboardingOrganization.layout = {
    titleKey: 'onboarding.organization.title',
    descriptionKey: 'onboarding.organization.description',
};
