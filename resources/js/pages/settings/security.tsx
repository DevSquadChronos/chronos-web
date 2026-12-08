import { Form, Head, Link } from '@inertiajs/react';
import { useRef } from 'react';
import { useTranslation } from 'react-i18next';
import SecurityController from '@/actions/App/Http/Controllers/Settings/SecurityController';
import Heading from '@/components/heading';
import InputError from '@/components/input-error';
import PasswordInput from '@/components/password-input';
import TwoFactorSetupCard from '@/components/two-factor-setup-card';
import { Button } from '@/components/ui/button';
import { Card, CardContent } from '@/components/ui/card';
import { Label } from '@/components/ui/label';
import { home } from '@/routes';

type Props = {
    readonly passwordRules: string;
    readonly hasPassword: boolean;
    readonly twoFactorEnabled: boolean;
    readonly twoFactorPending: boolean;
    readonly requiredByOrganizations: readonly {
        readonly name: string;
        readonly slug: string;
    }[];
};

function twoFactorBannerKey(enabled: boolean, many: boolean): string {
    if (enabled) {
        return many
            ? 'Two-factor authentication is on, so you meet the requirement of these organizations:'
            : 'Two-factor authentication is on, so you meet the requirement of this organization:';
    }

    return many
        ? 'These organizations require two-factor authentication. Set it up below to keep access:'
        : 'This organization requires two-factor authentication. Set it up below to keep access:';
}

export default function Security({
    passwordRules,
    hasPassword,
    twoFactorEnabled,
    twoFactorPending,
    requiredByOrganizations,
}: Props) {
    const { t } = useTranslation();
    const requiredByMany = requiredByOrganizations.length > 1;
    const passwordInput = useRef<HTMLInputElement>(null);
    const currentPasswordInput = useRef<HTMLInputElement>(null);

    return (
        <>
            <Head title={t('Security settings')} />

            {requiredByOrganizations.length > 0 && (
                <div
                    role="status"
                    className="mb-4 max-w-3xl rounded-md border border-amber-300 bg-amber-50 p-4 text-sm text-amber-900 dark:border-amber-500/40 dark:bg-amber-500/10 dark:text-amber-200"
                    data-test="two-factor-required-banner"
                >
                    <p>
                        {t(
                            twoFactorBannerKey(
                                twoFactorEnabled,
                                requiredByMany,
                            ),
                        )}
                    </p>
                    <ul className="mt-2 list-disc pl-5">
                        {requiredByOrganizations.map((organization) => (
                            <li key={organization.slug}>{organization.name}</li>
                        ))}
                    </ul>
                    {twoFactorEnabled && (
                        <p className="mt-2">
                            <Link
                                href={home()}
                                className="font-medium underline"
                            >
                                {t('Continue')}
                            </Link>
                        </p>
                    )}
                </div>
            )}

            <div className="mb-4 max-w-3xl">
                <TwoFactorSetupCard
                    enabled={twoFactorEnabled}
                    pending={twoFactorPending}
                    requiredByOrganization={requiredByOrganizations.length > 0}
                    passwordConfirmationRequired={hasPassword}
                />
            </div>

            <Form
                {...SecurityController.update.form()}
                options={{
                    preserveScroll: true,
                }}
                resetOnError={[
                    'password',
                    'password_confirmation',
                    'current_password',
                ]}
                resetOnSuccess
                onError={(errors) => {
                    if (errors.password) {
                        passwordInput.current?.focus();
                    }

                    if (errors.current_password) {
                        currentPasswordInput.current?.focus();
                    }
                }}
                className="max-w-3xl space-y-4"
            >
                {({ errors, processing }) => (
                    <>
                        <Card>
                            <CardContent>
                                <div className="space-y-6">
                                    <Heading
                                        variant="small"
                                        title={
                                            hasPassword
                                                ? t('Update password')
                                                : t('Set a password')
                                        }
                                        description={
                                            hasPassword
                                                ? t(
                                                      'Ensure your account is using a long, random password to stay secure',
                                                  )
                                                : t(
                                                      "Your account was created with Google and doesn't have a password yet. Set one below to also be able to log in with a password.",
                                                  )
                                        }
                                    />

                                    {hasPassword && (
                                        <div className="grid gap-2">
                                            <Label htmlFor="current_password">
                                                {t('Current password')}
                                            </Label>

                                            <PasswordInput
                                                id="current_password"
                                                ref={currentPasswordInput}
                                                name="current_password"
                                                className="mt-1 block w-full"
                                                autoComplete="current-password"
                                                placeholder={t(
                                                    'Current password',
                                                )}
                                            />

                                            <InputError
                                                message={
                                                    errors.current_password
                                                }
                                            />
                                        </div>
                                    )}

                                    <div className="grid gap-2">
                                        <Label htmlFor="password">
                                            {t('New password')}
                                        </Label>

                                        <PasswordInput
                                            id="password"
                                            ref={passwordInput}
                                            name="password"
                                            className="mt-1 block w-full"
                                            autoComplete="new-password"
                                            placeholder={t('New password')}
                                            passwordrules={passwordRules}
                                        />

                                        <InputError message={errors.password} />
                                    </div>

                                    <div className="grid gap-2">
                                        <Label htmlFor="password_confirmation">
                                            {t('Confirm password')}
                                        </Label>

                                        <PasswordInput
                                            id="password_confirmation"
                                            name="password_confirmation"
                                            className="mt-1 block w-full"
                                            autoComplete="new-password"
                                            placeholder={t('Confirm password')}
                                            passwordrules={passwordRules}
                                        />

                                        <InputError
                                            message={
                                                errors.password_confirmation
                                            }
                                        />
                                    </div>
                                </div>
                            </CardContent>
                        </Card>

                        <div className="flex justify-end">
                            <Button
                                disabled={processing}
                                data-test="update-password-button"
                            >
                                {t('Save')}{' '}
                            </Button>
                        </div>
                    </>
                )}
            </Form>
        </>
    );
}
