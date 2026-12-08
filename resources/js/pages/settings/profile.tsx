import { Form, Head, Link, router, usePage } from '@inertiajs/react';
import { useState } from 'react';
import { useTranslation } from 'react-i18next';
import { toast } from 'sonner';
import EmailNotificationsController from '@/actions/App/Http/Controllers/Settings/EmailNotificationsController';
import ProfileController from '@/actions/App/Http/Controllers/Settings/ProfileController';
import Heading from '@/components/heading';
import InputError from '@/components/input-error';
import ProfileAvatar from '@/components/profile-avatar';
import { Button } from '@/components/ui/button';
import { Card, CardContent } from '@/components/ui/card';
import { Input } from '@/components/ui/input';
import { Label } from '@/components/ui/label';
import { Switch } from '@/components/ui/switch';
import { send } from '@/routes/verification';
import type { Auth } from '@/types';

type PageProps = {
    auth: Auth;
};

function EmailNotificationsCard({
    weeklyTeamSummaryEnabled,
}: {
    readonly weeklyTeamSummaryEnabled: boolean;
}) {
    const { t } = useTranslation();
    const [saving, setSaving] = useState(false);

    const save = (enabled: boolean, isUndo = false) => {
        setSaving(true);
        router.patch(
            EmailNotificationsController.update.url(),
            { weekly_team_summary_enabled: enabled },
            {
                preserveScroll: true,
                preserveState: true,
                onSuccess: () => {
                    const message = enabled
                        ? t('Weekly team summary turned on')
                        : t('Weekly team summary turned off');

                    if (isUndo) {
                        toast.success(message);

                        return;
                    }

                    toast.success(message, {
                        duration: 5000,
                        action: {
                            label: t('Undo'),
                            onClick: () => save(!enabled, true),
                        },
                    });
                },
                onError: () => {
                    toast.error(
                        t("Couldn't save your email settings. Try again."),
                    );
                },
                onFinish: () => setSaving(false),
            },
        );
    };

    return (
        <Card id="email-notifications" className="scroll-mt-24">
            <CardContent>
                <div className="space-y-6">
                    <Heading
                        variant="small"
                        title={t('Email notifications')}
                        description={t('Choose which emails Chronos sends you')}
                    />

                    <div className="flex items-start justify-between gap-4 border-t pt-4">
                        <div className="grid gap-1">
                            <Label htmlFor="weekly-team-summary">
                                {t('Weekly team summary')}
                            </Label>
                            <p
                                id="weekly-team-summary-description"
                                className="text-sm text-muted-foreground"
                            >
                                {t(
                                    "Every Monday at 7:00, last week's hours for the people you oversee, with who needs attention. Applies to all your organizations.",
                                )}
                            </p>
                        </div>

                        <Switch
                            id="weekly-team-summary"
                            checked={weeklyTeamSummaryEnabled}
                            disabled={saving}
                            onCheckedChange={(checked) => save(checked)}
                            aria-describedby="weekly-team-summary-description"
                        />
                    </div>
                </div>
            </CardContent>
        </Card>
    );
}

export default function Profile({
    mustVerifyEmail,
    status,
    hasUploadedAvatar,
    canReceiveWeeklyTeamSummary,
    weeklyTeamSummaryEnabled,
}: {
    readonly mustVerifyEmail: boolean;
    readonly status?: string;
    readonly hasUploadedAvatar: boolean;
    readonly canReceiveWeeklyTeamSummary: boolean;
    readonly weeklyTeamSummaryEnabled: boolean;
}) {
    const { t } = useTranslation();
    const { auth } = usePage<PageProps>().props;

    return (
        <>
            <Head title={t('Profile settings')} />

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
                                            title={t('Profile')}
                                            description={t(
                                                'Update your name and email address',
                                            )}
                                        />

                                        <div className="grid gap-2">
                                            <Label htmlFor="name">
                                                {t('Name')}
                                            </Label>

                                            <Input
                                                id="name"
                                                className="mt-1 block w-full"
                                                defaultValue={auth.user.name}
                                                name="name"
                                                required
                                                autoComplete="name"
                                                placeholder={t('Full name')}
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
                                                {t('Email address')}
                                            </Label>

                                            <Input
                                                id="email"
                                                type="email"
                                                className="mt-1 block w-full"
                                                defaultValue={auth.user.email}
                                                name="email"
                                                required
                                                autoComplete="username"
                                                placeholder={t('Email address')}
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
                                                            'Your email address is unverified.',
                                                        )}{' '}
                                                        <Link
                                                            href={send()}
                                                            as="button"
                                                            className="text-foreground underline decoration-slate-300 underline-offset-4 transition-colors duration-300 ease-out hover:decoration-current! dark:decoration-slate-500"
                                                        >
                                                            {t(
                                                                'Click here to re-send the verification email.',
                                                            )}
                                                        </Link>
                                                    </p>

                                                    {status ===
                                                        'verification-link-sent' && (
                                                        <div className="mt-2 text-sm font-medium text-green-600 dark:text-green-400">
                                                            {t(
                                                                'A new verification link has been sent to your email address.',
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
                                    {t('Save')}{' '}
                                </Button>
                            </div>
                        </>
                    )}
                </Form>

                {canReceiveWeeklyTeamSummary && (
                    <EmailNotificationsCard
                        weeklyTeamSummaryEnabled={weeklyTeamSummaryEnabled}
                    />
                )}
            </div>
        </>
    );
}
