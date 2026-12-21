import { Form, Head, Link, router, usePage } from '@inertiajs/react';
import { useState } from 'react';
import { useTranslation } from 'react-i18next';
import { toast } from 'sonner';
import EmailNotificationsController from '@/actions/App/Http/Controllers/Settings/EmailNotificationsController';
import ProfileController from '@/actions/App/Http/Controllers/Settings/ProfileController';
import InputError from '@/components/input-error';
import SettingSwitchRow from '@/components/organization-settings/setting-switch-row';
import SettingsSection, {
    SettingsSaveFooter,
} from '@/components/organization-settings/settings-section';
import ProfileAvatar from '@/components/profile-avatar';
import { Input } from '@/components/ui/input';
import { Label } from '@/components/ui/label';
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
        <SettingsSection
            id="email-notifications"
            className="scroll-mt-24"
            title={t('Email notifications')}
            description={t('Choose which emails Chronos sends you')}
        >
            <SettingSwitchRow
                id="weekly-team-summary"
                className="border-t pt-4"
                textClassName="grid gap-1"
                label={t('Weekly team summary')}
                descriptionId="weekly-team-summary-description"
                ariaDescribedBy="weekly-team-summary-description"
                description={t(
                    "Every Monday at 7:00, last week's hours for the people you oversee, with who needs attention. Applies to all your organizations.",
                )}
                checked={weeklyTeamSummaryEnabled}
                disabled={saving}
                onCheckedChange={(checked) => save(checked)}
            />
        </SettingsSection>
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
                            <SettingsSection
                                title={t('Profile')}
                                description={t(
                                    'Update your name and email address',
                                )}
                            >
                                <div className="grid gap-2">
                                    <Label htmlFor="name">{t('Name')}</Label>

                                    <Input
                                        id="name"
                                        className="mt-1 block w-full"
                                        defaultValue={auth.user.name}
                                        name="name"
                                        required
                                        autoComplete="name"
                                        placeholder={t('Full name')}
                                        aria-invalid={Boolean(errors.name)}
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
                                        aria-invalid={Boolean(errors.email)}
                                    />

                                    <InputError
                                        className="mt-2"
                                        message={errors.email}
                                    />
                                </div>

                                {mustVerifyEmail &&
                                    auth.user.email_verified_at === null && (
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
                            </SettingsSection>

                            <SettingsSaveFooter
                                processing={processing}
                                dataTest="update-profile-button"
                            >
                                {t('Save')}
                            </SettingsSaveFooter>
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
