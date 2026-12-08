import { Form, Head } from '@inertiajs/react';
import { useTranslation } from 'react-i18next';
import TextLink from '@/components/text-link';
import { Button } from '@/components/ui/button';
import { Spinner } from '@/components/ui/spinner';
import { logout } from '@/routes';
import { send } from '@/routes/verification';

export default function VerifyEmail({ status }: { readonly status?: string }) {
    const { t } = useTranslation();

    return (
        <>
            <Head title={t('Email verification')} />

            {status === 'verification-link-sent' && (
                <div className="mb-4 text-center text-sm font-medium text-green-600 dark:text-green-400">
                    {t(
                        'A new verification link has been sent to the email address you provided during registration.',
                    )}
                </div>
            )}

            <Form
                {...send.form()}
                className="flex flex-col items-center gap-5 text-center"
            >
                {({ processing }) => (
                    <>
                        <Button
                            size="lg"
                            display="block"
                            disabled={processing}
                            variant="outline-neutral"
                        >
                            {processing && <Spinner />}
                            {t('Resend verification email')}
                        </Button>

                        <TextLink href={logout()} className="text-sm">
                            {t('Sign out')}
                        </TextLink>
                    </>
                )}
            </Form>
        </>
    );
}

VerifyEmail.layout = {
    titleKey: 'Email verification',
    descriptionKey:
        'Please verify your email address by clicking on the link we just emailed to you.',
};
