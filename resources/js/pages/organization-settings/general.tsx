import { Form, Head, useForm, usePage } from '@inertiajs/react';
import { useTranslation } from 'react-i18next';
import OrganizationController from '@/actions/App/Http/Controllers/Settings/OrganizationController';
import InputError from '@/components/input-error';
import SettingSwitchRow from '@/components/organization-settings/setting-switch-row';
import SettingsSection, {
    SettingsSaveFooter,
} from '@/components/organization-settings/settings-section';
import TimezoneCombobox from '@/components/time/timezone-combobox';
import { Input } from '@/components/ui/input';
import { Label } from '@/components/ui/label';
import { update as updateOrganizationCreation } from '@/routes/organization/organizationCreation';
import { update as updatePtoRequests } from '@/routes/organization/ptoRequests';
import { update as updateTimezone } from '@/routes/organization/timezone';
import { update as updateTwoFactor } from '@/routes/organization/twoFactor';

type Props = {
    readonly organization: {
        name: string;
        slug: string;
        requireTwoFactor: boolean;
        timezone: string;
        allowPtoRequests: boolean;
        timeOffAllowanceHours: number | null;
    };
    readonly canManageOrganizationCreation: boolean;
};

export default function General({
    organization,
    canManageOrganizationCreation,
}: Props) {
    const { t } = useTranslation();
    const { can } = usePage().props;
    const canUpdateTimezone = can.organization.manageOrganization;

    const twoFactorForm = useForm({
        require_two_factor: organization.requireTwoFactor,
    });
    const timezoneForm = useForm({
        timezone: organization.timezone,
    });

    const ptoRequestsForm = useForm({
        pto_requests_enabled: organization.allowPtoRequests,
        time_off_allowance_hours:
            organization.timeOffAllowanceHours?.toString() ?? '',
    });

    return (
        <>
            <Head title={t('Organization settings')} />

            <Form
                {...OrganizationController.update.form({
                    organization: organization.slug,
                })}
                options={{ preserveScroll: true }}
                className="max-w-3xl space-y-4"
            >
                {({ errors, processing }) => (
                    <>
                        <SettingsSection
                            title={t('Organization')}
                            description={t("Update your organization's name")}
                        >
                            <div className="grid gap-2">
                                <Label htmlFor="name">{t('Name')}</Label>
                                <Input
                                    id="name"
                                    type="text"
                                    required
                                    minLength={2}
                                    maxLength={60}
                                    name="name"
                                    defaultValue={organization.name}
                                />
                                <InputError message={errors.name} />
                            </div>
                        </SettingsSection>

                        <SettingsSaveFooter processing={processing}>
                            {t('Save')}
                        </SettingsSaveFooter>
                    </>
                )}
            </Form>

            <form
                className="mt-4 max-w-3xl space-y-4"
                onSubmit={(event) => {
                    event.preventDefault();

                    twoFactorForm.put(
                        updateTwoFactor.url({
                            organization: organization.slug,
                        }),
                        { preserveScroll: true },
                    );
                }}
            >
                <SettingsSection
                    title={t('Security')}
                    description={t(
                        'Control how members sign in to this organization',
                    )}
                >
                    <SettingSwitchRow
                        id="require_two_factor"
                        label={t('Require two-factor authentication')}
                        description={t(
                            'Members without two-factor authentication are asked to set it up at their next login before they can access the organization. Turning this off does not remove two-factor authentication from accounts that already use it.',
                        )}
                        checked={twoFactorForm.data.require_two_factor}
                        onCheckedChange={(checked) =>
                            twoFactorForm.setData('require_two_factor', checked)
                        }
                    />

                    <InputError
                        message={twoFactorForm.errors.require_two_factor}
                    />
                </SettingsSection>

                <SettingsSaveFooter
                    processing={twoFactorForm.processing}
                    dataTest="update-two-factor-requirement-button"
                >
                    {t('Save')}
                </SettingsSaveFooter>
            </form>

            <form
                className="mt-4 max-w-3xl space-y-4"
                onSubmit={(event) => {
                    event.preventDefault();

                    if (!canUpdateTimezone) {
                        return;
                    }

                    timezoneForm.put(
                        updateTimezone.url({
                            organization: organization.slug,
                        }),
                        { preserveScroll: true },
                    );
                }}
            >
                <SettingsSection
                    title={t('Time zone')}
                    description={t(
                        'Hours and days across the organization are shown in this time zone',
                    )}
                >
                    <div className="grid gap-2">
                        <Label htmlFor="timezone">{t('Time zone')}</Label>
                        <TimezoneCombobox
                            id="timezone"
                            value={timezoneForm.data.timezone}
                            organizationTimezone={organization.timezone}
                            onValueChange={(value) =>
                                timezoneForm.setData('timezone', value)
                            }
                            disabled={!canUpdateTimezone}
                        />
                        {!canUpdateTimezone && (
                            <p className="text-sm text-muted-foreground">
                                {t(
                                    'You do not have permission to change the time zone.',
                                )}
                            </p>
                        )}
                        <InputError message={timezoneForm.errors.timezone} />
                    </div>
                </SettingsSection>

                {canUpdateTimezone && (
                    <SettingsSaveFooter
                        processing={timezoneForm.processing}
                        dataTest="update-timezone-button"
                    >
                        {t('Save')}
                    </SettingsSaveFooter>
                )}
            </form>

            <form
                className="mt-4 max-w-3xl space-y-4"
                onSubmit={(event) => {
                    event.preventDefault();

                    ptoRequestsForm.put(
                        updatePtoRequests.url({
                            organization: organization.slug,
                        }),
                        { preserveScroll: true },
                    );
                }}
            >
                <SettingsSection
                    title={t('Time off')}
                    description={t('Control how members request paid time off')}
                >
                    <SettingSwitchRow
                        id="pto_requests_enabled"
                        label={t('Allow members to request paid time off')}
                        description={t(
                            'Members can request paid time off for a day and someone who can approve time off approves or declines it. Turning this off hides the paid time off flow in the web app.',
                        )}
                        checked={ptoRequestsForm.data.pto_requests_enabled}
                        onCheckedChange={(checked) =>
                            ptoRequestsForm.setData(
                                'pto_requests_enabled',
                                checked,
                            )
                        }
                    />

                    <InputError
                        message={ptoRequestsForm.errors.pto_requests_enabled}
                    />

                    <div className="grid gap-2">
                        <Label htmlFor="time_off_allowance_hours">
                            {t('Yearly time-off allowance (hours)')}
                        </Label>
                        <Input
                            id="time_off_allowance_hours"
                            type="number"
                            inputMode="decimal"
                            min={0}
                            max={8784}
                            step={0.5}
                            className="max-w-40"
                            value={
                                ptoRequestsForm.data.time_off_allowance_hours
                            }
                            onChange={(event) =>
                                ptoRequestsForm.setData(
                                    'time_off_allowance_hours',
                                    event.target.value,
                                )
                            }
                        />
                        <p className="text-sm text-muted-foreground">
                            {t(
                                'Hours of paid time off each member can take per calendar year. It resets on 1 January. Leave it empty for no limit.',
                            )}
                        </p>
                        <InputError
                            message={
                                ptoRequestsForm.errors.time_off_allowance_hours
                            }
                        />
                    </div>
                </SettingsSection>

                <SettingsSaveFooter
                    processing={ptoRequestsForm.processing}
                    dataTest="update-pto-requests-button"
                >
                    {t('Save')}
                </SettingsSaveFooter>
            </form>

            {canManageOrganizationCreation && (
                <OrganizationCreationForm
                    organizationSlug={organization.slug}
                    enabled={can.createOrganization}
                />
            )}
        </>
    );
}

function OrganizationCreationForm({
    organizationSlug,
    enabled,
}: {
    readonly organizationSlug: string;
    readonly enabled: boolean;
}) {
    const { t } = useTranslation();
    const form = useForm({
        allow_organization_creation: enabled,
    });

    return (
        <form
            className="mt-4 max-w-3xl space-y-4"
            onSubmit={(event) => {
                event.preventDefault();

                form.put(
                    updateOrganizationCreation.url({
                        organization: organizationSlug,
                    }),
                    { preserveScroll: true },
                );
            }}
        >
            <SettingsSection
                title={t('Organization creation')}
                description={t(
                    'Control whether new organizations can be created on the platform',
                )}
            >
                <SettingSwitchRow
                    id="allow_organization_creation"
                    label={t('Allow organization creation')}
                    description={t(
                        'When off, nobody can create a new organization. Existing organizations and their members are not affected.',
                    )}
                    checked={form.data.allow_organization_creation}
                    onCheckedChange={(checked) =>
                        form.setData('allow_organization_creation', checked)
                    }
                />

                <InputError message={form.errors.allow_organization_creation} />
            </SettingsSection>

            <SettingsSaveFooter
                processing={form.processing}
                dataTest="update-organization-creation-button"
            >
                {t('Save')}
            </SettingsSaveFooter>
        </form>
    );
}
