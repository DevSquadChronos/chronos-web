import { Form, Head, Link, usePage } from '@inertiajs/react';
import { useTranslation } from 'react-i18next';
import ProfileController from '@/actions/App/Http/Controllers/Settings/ProfileController';
import Heading from '@/components/heading';
import InputError from '@/components/input-error';
import ProfileAvatar from '@/components/profile-avatar';
import { Button } from '@/components/ui/button';
import { Card, CardContent } from '@/components/ui/card';
import { Input } from '@/components/ui/input';
import { Label } from '@/components/ui/label';
import { send } from '@/routes/verification';
import type { Auth } from '@/types';

type PageProps = {
    auth: Auth;
};

export default function Profile({
    mustVerifyEmail,
    status,
    hasUploadedAvatar,
}: {
    readonly mustVerifyEmail: boolean;
    readonly status?: string;
    readonly hasUploadedAvatar: boolean;
}) {
    const { t } = useTranslation();
    const { auth } = usePage<PageProps>().props;

    return (
        <>
            <Head title={t('settings.profile.title')} />

            <div className="max-w-3xl space-y-4">
                <ProfileAvatar
                    user={auth.user}
                    hasUploadedAvatar={hasUploadedAvatar}
                />

                <Form
                    {...ProfileController.update.form()}
                    options={{
                        preserveScroll: true,
                    }}
                    className="space-y-4"
                >
                    {({ processing, errors }) => (
                        <>
                            <Card>
                                <CardContent>
                                    <div className="space-y-6">
                                        <Heading
                                            variant="small"
                                            title={t(
                                                'settings.profile.heading',
                                            )}
                                            description={t(
                                                'settings.profile.headingDescription',
                                            )}
                                        />

                                        <div className="grid gap-2">
                                            <Label htmlFor="name">
                                                {t('common.name')}
                                            </Label>

                                            <Input
                                                id="name"
                                                className="mt-1 block w-full"
                                                defaultValue={auth.user.name}
                                                name="name"
                                                required
                                                autoComplete="name"
                                                placeholder={t(
                                                    'settings.profile.fullName',
                                                )}
                                                aria-invalid={Boolean(
                                                    errors.name,
                                                )}
                                            />

                                            <InputError
                                                className="mt-2"
                                                message={errors.name}
                                            />
                                        </div>

                                        <div className="grid gap-2">
                                            <Label htmlFor="email">
                                                {t(
                                                    'settings.profile.emailAddress',
                                                )}
                                            </Label>

                                            <Input
                                                id="email"
                                                type="email"
                                                className="mt-1 block w-full"
                                                defaultValue={auth.user.email}
                                                name="email"
                                                required
                                                autoComplete="username"
                                                placeholder={t(
                                                    'settings.profile.emailAddress',
                                                )}
                                                aria-invalid={Boolean(
                                                    errors.email,
                                                )}
                                            />

                                            <InputError
                                                className="mt-2"
                                                message={errors.email}
                                            />
                                        </div>

                                        {mustVerifyEmail &&
                                            auth.user.email_verified_at ===
                                                null && (
                                                <div>
                                                    <p className="-mt-4 text-sm text-muted-foreground">
                                                        {t(
                                                            'settings.profile.unverifiedEmail',
                                                        )}{' '}
                                                        <Link
                                                            href={send()}
                                                            as="button"
                                                            className="text-foreground underline decoration-slate-300 underline-offset-4 transition-colors duration-300 ease-out hover:decoration-current! dark:decoration-slate-500"
                                                        >
                                                            {t(
                                                                'settings.profile.resendVerification',
                                                            )}
                                                        </Link>
                                                    </p>

                                                    {status ===
                                                        'verification-link-sent' && (
                                                        <div className="mt-2 text-sm font-medium text-green-600 dark:text-green-400">
                                                            {t(
                                                                'settings.profile.verificationSent',
                                                            )}
                                                        </div>
                                                    )}
                                                </div>
                                            )}
                                    </div>
                                </CardContent>
                            </Card>

                            <div className="flex justify-end">
                                <Button
                                    disabled={processing}
                                    data-test="update-profile-button"
                                >
                                    {t('common.save')}{' '}
                                </Button>
                            </div>
                        </>
                    )}
                </Form>
            </div>
        </>
    );
}
