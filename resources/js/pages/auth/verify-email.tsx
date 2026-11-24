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
            <Head title={t('auth.verifyEmail.headTitle')} />

            {status === 'verification-link-sent' && (
                <div className="mb-4 text-center text-sm font-medium text-green-600 dark:text-green-400">
                    {t('auth.verifyEmail.sentNotice')}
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
                            {t('auth.verifyEmail.resend')}
                        </Button>

                        <TextLink href={logout()} className="text-sm">
                            {t('auth.verifyEmail.logOut')}
                        </TextLink>
                    </>
                )}
            </Form>
        </>
    );
}

VerifyEmail.layout = {
    titleKey: 'auth.verifyEmail.title',
    descriptionKey: 'auth.verifyEmail.description',
};
