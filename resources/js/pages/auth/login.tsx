import type { FormComponentRef } from '@inertiajs/core';
import { Form, Head, usePage } from '@inertiajs/react';
import { useRef, useState } from 'react';
import { useTranslation } from 'react-i18next';
import Divider from '@/components/divider';
import GoogleAuthButton from '@/components/google-auth-button';
import InputError from '@/components/input-error';
import PasswordInput from '@/components/password-input';
import TextLink from '@/components/text-link';
import { Button } from '@/components/ui/button';
import { Input } from '@/components/ui/input';
import { Label } from '@/components/ui/label';
import { Spinner } from '@/components/ui/spinner';
import AuthSplitLayout from '@/layouts/auth/auth-split-layout';
import { register } from '@/routes';
import { store } from '@/routes/login';
import { request } from '@/routes/password';

type Props = {
    readonly status?: string;
    readonly canResetPassword: boolean;
    readonly email?: string;
};

const EMAIL_PATTERN = /^[^\s@]+@[^\s@.]+\.[^\s@]+$/;

export default function Login({ status, canResetPassword, email }: Props) {
    const { t } = useTranslation();
    const [redirectedEmailError, setRedirectedEmailError] = useState<
        string | undefined
    >(usePage().props.errors.email);
    const formRef = useRef<FormComponentRef>(null);
    const emailInputRef = useRef<HTMLInputElement>(null);
    const passwordInputRef = useRef<HTMLInputElement>(null);

    const validateBeforeSubmit = (): false | void => {
        setRedirectedEmailError(undefined);

        const form = formRef.current;

        if (!form) {
            return;
        }

        const data = form.getData();
        const errors: { email?: string; password?: string } = {};

        if (!email && !EMAIL_PATTERN.test(String(data.email ?? '').trim())) {
            errors.email = t('Enter a valid email address');
        }

        if (!data.password) {
            errors.password = t('Enter your password');
        }

        if (!errors.email && !errors.password) {
            return;
        }

        form.clearErrors();
        form.setError(errors);
        (errors.email ? emailInputRef : passwordInputRef).current?.focus();

        return false;
    };

    return (
        <>
            <Head title={t('Sign in')} />

            <Form
                {...store.form()}
                ref={formRef}
                noValidate
                onBefore={validateBeforeSubmit}
                resetOnSuccess={['password']}
                className="flex flex-col"
            >
                {({ processing, errors, clearErrors }) => (
                    <>
                        <div className="flex flex-col gap-2">
                            <Label htmlFor="email" className="font-semibold">
                                {t('Email')}
                            </Label>
                            <Input
                                ref={emailInputRef}
                                id="email"
                                type="email"
                                name="email"
                                required
                                autoFocus
                                autoComplete="email"
                                placeholder="you@company.com"
                                defaultValue={email}
                                readOnly={!!email}
                                onChange={() => {
                                    clearErrors('email');
                                    setRedirectedEmailError(undefined);
                                }}
                                aria-invalid={
                                    !!(errors.email ?? redirectedEmailError)
                                }
                                aria-describedby={
                                    (errors.email ?? redirectedEmailError)
                                        ? 'email-error'
                                        : undefined
                                }
                            />
                            <InputError
                                id="email-error"
                                message={errors.email ?? redirectedEmailError}
                            />
                        </div>

                        <div className="mt-[22px] flex flex-col gap-2">
                            <div className="flex items-baseline justify-between gap-3">
                                <Label
                                    htmlFor="password"
                                    className="font-semibold"
                                >
                                    {t('Password')}
                                </Label>
                                {canResetPassword && (
                                    <TextLink
                                        href={request()}
                                        className="text-[13px]"
                                    >
                                        {t('Forgot password?')}
                                    </TextLink>
                                )}
                            </div>
                            <PasswordInput
                                ref={passwordInputRef}
                                id="password"
                                name="password"
                                required
                                autoComplete="current-password"
                                placeholder="••••••••"
                                onChange={() => clearErrors('password')}
                                aria-invalid={!!errors.password}
                                aria-describedby={
                                    errors.password
                                        ? 'password-error'
                                        : undefined
                                }
                            />
                            <InputError
                                id="password-error"
                                message={errors.password}
                            />
                        </div>

                        <input type="hidden" name="remember" value="1" />

                        <Button
                            type="submit"
                            size="lg"
                            display="block"
                            className="mt-7"
                            aria-busy={processing}
                            disabled={processing}
                            data-test="login-button"
                        >
                            {processing && <Spinner />}
                            {processing ? t('Signing in…') : t('Sign in')}
                        </Button>

                        <Divider className="my-[22px]" />

                        <GoogleAuthButton intent="login" />

                        <p className="mt-[22px] text-center text-[13px] text-muted-foreground">
                            {t("Don't have an account?")}{' '}
                            <TextLink href={register()}>
                                {t('Sign up')}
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

Login.layout = {
    component: AuthSplitLayout,
    props: {
        eyebrowKey: 'Sign in',
        titleKey: 'Welcome back',
        descriptionKey: 'Sign in to your Chronos workspace.',
    },
};
