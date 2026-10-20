import { Form, Head } from '@inertiajs/react';
import { useState } from 'react';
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
    const [password, setPassword] = useState('');
    const passwordValid = isPasswordPolicySatisfied(passwordPolicy, password);

    return (
        <>
            <Head title="Register" />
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
                                <Label htmlFor="name">Name</Label>
                                <Input
                                    variant="brand"
                                    id="name"
                                    type="text"
                                    required
                                    autoFocus
                                    autoComplete="name"
                                    name="name"
                                    placeholder="Full name"
                                />
                                <InputError
                                    variant="brand"
                                    message={errors.name}
                                    className="mt-2"
                                />
                            </div>

                            <div className="grid gap-2">
                                <Label htmlFor="email">Email address</Label>
                                <Input
                                    variant="brand"
                                    id="email"
                                    type="email"
                                    required
                                    autoComplete="email"
                                    name="email"
                                    placeholder="email@example.com"
                                    defaultValue={email}
                                    readOnly={!!email}
                                />
                                <InputError
                                    variant="brand"
                                    message={errors.email}
                                />
                            </div>

                            <div className="grid gap-2">
                                <Label htmlFor="password">Password</Label>
                                <PasswordInput
                                    variant="brand"
                                    id="password"
                                    required
                                    autoComplete="new-password"
                                    name="password"
                                    placeholder="Password"
                                    passwordrules={passwordRules}
                                    onChange={(event) =>
                                        setPassword(event.target.value)
                                    }
                                />
                                <InputError
                                    variant="brand"
                                    message={errors.password}
                                />
                                <PasswordRequirements
                                    policy={passwordPolicy}
                                    password={password}
                                />
                            </div>

                            <div className="grid gap-2">
                                <Label htmlFor="password_confirmation">
                                    Confirm password
                                </Label>
                                <PasswordInput
                                    variant="brand"
                                    id="password_confirmation"
                                    required
                                    autoComplete="new-password"
                                    name="password_confirmation"
                                    placeholder="Confirm password"
                                    passwordrules={passwordRules}
                                />
                                <InputError
                                    variant="brand"
                                    message={errors.password_confirmation}
                                />
                            </div>
                        </div>

                        <Button
                            type="submit"
                            variant="brand"
                            display="block"
                            data-test="register-user-button"
                            disabled={!passwordValid}
                        >
                            {processing && <Spinner />}
                            Create account
                        </Button>

                        <Divider />

                        <GoogleAuthButton intent="register" />

                        <p className="text-center text-[13px] text-auth-text-3">
                            Already have an account?{' '}
                            <TextLink href={login()}>Log in</TextLink>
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
    title: 'Create an account',
    description: 'Enter your details below to create your account',
};
