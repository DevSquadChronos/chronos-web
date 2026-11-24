import { Form, Head } from '@inertiajs/react';
import { Trans, useTranslation } from 'react-i18next';
import InputError from '@/components/input-error';
import TextLink from '@/components/text-link';
import { Button } from '@/components/ui/button';
import { Input } from '@/components/ui/input';
import { Label } from '@/components/ui/label';
import { Spinner } from '@/components/ui/spinner';
import { login } from '@/routes';
import { email } from '@/routes/password';

export default function ForgotPassword({
    status,
}: {
    readonly status?: string;
}) {
    const { t } = useTranslation();

    return (
        <>
            <Head title={t('auth.forgotPassword.headTitle')} />

            {status && (
                <div className="mb-4 text-center text-sm font-medium text-green-600 dark:text-green-400">
                    {status}
                </div>
            )}

            <div className="flex flex-col gap-5">
                <Form {...email.form()} className="flex flex-col gap-5">
                    {({ processing, errors }) => (
                        <>
                            <div className="grid gap-2">
                                <Label htmlFor="email">
                                    {t('auth.fields.emailAddress')}
                                </Label>
                                <Input
                                    id="email"
                                    type="email"
                                    name="email"
                                    autoComplete="off"
                                    autoFocus
                                    placeholder="email@example.com"
                                />

                                <InputError message={errors.email} />
                            </div>

                            <Button
                                type="submit"
                                size="lg"
                                display="block"
                                disabled={processing}
                                data-test="email-password-reset-link-button"
                            >
                                {processing && <Spinner />}
                                {t('auth.forgotPassword.submit')}
                            </Button>
                        </>
                    )}
                </Form>

                <p className="text-center text-[13px] text-muted-foreground">
                    <Trans
                        i18nKey="auth.forgotPassword.returnToLogin"
                        components={{
                            link: <TextLink href={login()} />,
                        }}
                    />
                </p>
            </div>
        </>
    );
}

ForgotPassword.layout = {
    titleKey: 'auth.forgotPassword.title',
    descriptionKey: 'auth.forgotPassword.description',
};
