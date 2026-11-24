import { Form, Head } from '@inertiajs/react';
import { useState } from 'react';
import { useTranslation } from 'react-i18next';
import Divider from '@/components/divider';
import GoogleAuthButton from '@/components/google-auth-button';
import InputError from '@/components/input-error';
import PasswordInput from '@/components/password-input';
import PasswordRequirements, {
    isPasswordPolicySatisfied,
} from '@/components/password-requirements';
import type { PasswordPolicy } from '@/components/password-requirements';
import TextLink from '@/components/text-link';
import { Button } from '@/components/ui/button';
import { Input } from '@/components/ui/input';
import { Label } from '@/components/ui/label';
import { Spinner } from '@/components/ui/spinner';
import { login } from '@/routes';
import { store } from '@/routes/register';

type Props = {
    readonly passwordRules: string;
    readonly passwordPolicy: PasswordPolicy;
    readonly status?: string;
    readonly email?: string;
};

export default function Register({
    passwordRules,
    passwordPolicy,
    status,
    email,
}: Props) {
    const { t } = useTranslation();
    const [password, setPassword] = useState('');
    const passwordValid = isPasswordPolicySatisfied(passwordPolicy, password);

    return (
        <>
            <Head title={t('auth.register.headTitle')} />
            <Form
                {...store.form()}
                resetOnSuccess={['password', 'password_confirmation']}
                disableWhileProcessing
                className="flex flex-col gap-5"
            >
                {({ processing, errors }) => (
                    <>
                        <div className="grid gap-4">
                            <div className="grid gap-2">
                                <Label htmlFor="name">{t('common.name')}</Label>
                                <Input
                                    id="name"
                                    maxLength={255}
                                    type="text"
                                    required
                                    autoFocus
                                    autoComplete="name"
                                    name="name"
                                    placeholder={t('auth.fields.fullName')}
                                />
                                <InputError
                                    message={errors.name}
                                    className="mt-2"
                                />
                            </div>

                            <div className="grid gap-2">
                                <Label htmlFor="email">
                                    {t('auth.fields.emailAddress')}
                                </Label>
                                <Input
                                    id="email"
                                    type="email"
                                    required
                                    autoComplete="email"
                                    name="email"
                                    placeholder="email@example.com"
                                    defaultValue={email}
                                    readOnly={!!email}
                                />
                                <InputError message={errors.email} />
                            </div>

                            <div className="grid gap-2">
                                <Label htmlFor="password">
                                    {t('auth.fields.password')}
                                </Label>
                                <PasswordInput
                                    id="password"
                                    required
                                    autoComplete="new-password"
                                    name="password"
                                    placeholder={t('auth.fields.password')}
                                    passwordrules={passwordRules}
                                    onChange={(event) =>
                                        setPassword(event.target.value)
                                    }
                                />
                                <InputError message={errors.password} />
                                <PasswordRequirements
                                    policy={passwordPolicy}
                                    password={password}
                                />
                            </div>

                            <div className="grid gap-2">
                                <Label htmlFor="password_confirmation">
                                    {t('auth.fields.confirmPassword')}
                                </Label>
                                <PasswordInput
                                    id="password_confirmation"
                                    required
                                    autoComplete="new-password"
                                    name="password_confirmation"
                                    placeholder={t(
                                        'auth.fields.confirmPassword',
                                    )}
                                    passwordrules={passwordRules}
                                />
                                <InputError
                                    message={errors.password_confirmation}
                                />
                            </div>
                        </div>

                        <Button
                            type="submit"
                            size="lg"
                            display="block"
                            data-test="register-user-button"
                            disabled={!passwordValid}
                        >
                            {processing && <Spinner />}
                            {t('auth.register.createAccount')}
                        </Button>

                        <Divider />

                        <GoogleAuthButton intent="register" />

                        <p className="text-center text-[13px] text-muted-foreground">
                            {t('auth.register.haveAccount')}{' '}
                            <TextLink href={login()}>
                                {t('auth.register.logIn')}
                            </TextLink>
                        </p>
                    </>
                )}
            </Form>

            {status && (
                <div className="mb-4 text-center text-sm font-medium text-green-600 dark:text-green-400">
                    {status}
                </div>
            )}
        </>
    );
}

Register.layout = {
    titleKey: 'auth.register.title',
    descriptionKey: 'auth.register.description',
};
