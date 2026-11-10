import { Form, Head } from '@inertiajs/react';
import { useRef, useState } from 'react';
import InputError from '@/components/input-error';
import { Button } from '@/components/ui/button';
import { Input } from '@/components/ui/input';
import { Label } from '@/components/ui/label';
import { Spinner } from '@/components/ui/spinner';
import AuthSplitLayout from '@/layouts/auth/auth-split-layout';
import { store } from '@/routes/two-factor/login';

export default function TwoFactorChallenge() {
    const [useRecoveryCode, setUseRecoveryCode] = useState(false);
    const inputRef = useRef<HTMLInputElement>(null);

    const field = useRecoveryCode ? 'recovery_code' : 'code';

    return (
        <>
            <Head title="Two-factor authentication" />

            <Form
                {...store.form()}
                key={field}
                resetOnError
                onError={() => inputRef.current?.focus()}
                className="flex flex-col"
            >
                {({ processing, errors, clearErrors }) => (
                    <>
                        <div className="flex flex-col gap-2">
                            <Label htmlFor={field} className="font-semibold">
                                {useRecoveryCode
                                    ? 'Recovery code'
                                    : 'Authentication code'}
                            </Label>
                            <Input
                                ref={inputRef}
                                id={field}
                                name={field}
                                required
                                autoFocus
                                autoComplete="one-time-code"
                                inputMode={useRecoveryCode ? 'text' : 'numeric'}
                                maxLength={useRecoveryCode ? undefined : 6}
                                placeholder={
                                    useRecoveryCode
                                        ? 'xxxxxxxxxx-xxxxxxxxxx'
                                        : '123456'
                                }
                                onChange={() => clearErrors(field)}
                                aria-invalid={!!errors[field]}
                                aria-describedby={
                                    errors[field] ? `${field}-error` : undefined
                                }
                            />
                            <InputError
                                id={`${field}-error`}
                                message={errors[field]}
                            />
                        </div>

                        <Button
                            type="submit"
                            size="lg"
                            display="block"
                            className="mt-7"
                            aria-busy={processing}
                            disabled={processing}
                            data-test="two-factor-login-button"
                        >
                            {processing && <Spinner />}
                            {processing ? 'Verifying…' : 'Continue'}
                        </Button>

                        <button
                            type="button"
                            className="mt-[22px] text-center text-[13px] text-muted-foreground underline underline-offset-4 hover:text-foreground"
                            data-test="toggle-recovery-code-button"
                            onClick={() =>
                                setUseRecoveryCode((current) => !current)
                            }
                        >
                            {useRecoveryCode
                                ? 'Use an authentication code instead'
                                : 'Use a recovery code instead'}
                        </button>

                        <p
                            className="mt-4 text-center text-[13px] text-muted-foreground"
                            data-test="two-factor-lost-access-help"
                        >
                            If you no longer have access to your authenticator
                            app or your recovery codes, please contact our
                            support team and they will assist you.
                        </p>
                    </>
                )}
            </Form>
        </>
    );
}

TwoFactorChallenge.layout = {
    component: AuthSplitLayout,
    props: {
        eyebrow: 'Two-factor authentication',
        title: 'Confirm it is you',
        description:
            'Enter the code from your authenticator app, or one of your recovery codes.',
    },
};
