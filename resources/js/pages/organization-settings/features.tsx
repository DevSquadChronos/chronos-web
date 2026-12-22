import { Head, useForm } from '@inertiajs/react';
import { useTranslation } from 'react-i18next';
import InputError from '@/components/input-error';
import SettingSwitchRow from '@/components/organization-settings/setting-switch-row';
import SettingsSection, {
    SettingsSaveFooter,
} from '@/components/organization-settings/settings-section';
import { useCurrentOrganization } from '@/hooks/use-current-organization';
import { update as updateFeatures } from '@/routes/features';

type Props = {
    readonly features: {
        productManagerReportingLine: boolean;
    };
};

export default function Features({ features }: Props) {
    const { t } = useTranslation();
    const currentOrganization = useCurrentOrganization();

    const form = useForm({
        product_manager_reporting_line: features.productManagerReportingLine,
    });

    if (!currentOrganization) {
        return null;
    }

    return (
        <>
            <Head title={t('Feature settings')} />

            <form
                className="max-w-3xl space-y-4"
                onSubmit={(event) => {
                    event.preventDefault();

                    form.put(
                        updateFeatures.url({
                            organization: currentOrganization.slug,
                        }),
                        { preserveScroll: true },
                    );
                }}
            >
                <SettingsSection
                    title={t('Features')}
                    description={t(
                        'Turn optional features on or off for this organization',
                    )}
                >
                    <SettingSwitchRow
                        id="product_manager_reporting_line"
                        label={t('Product Manager reporting line')}
                        description={t(
                            'Lets admins set who each Product Manager reports to from the member page. When off, the reporting line is hidden and no reporting relationships are shown.',
                        )}
                        checked={form.data.product_manager_reporting_line}
                        onCheckedChange={(checked) =>
                            form.setData(
                                'product_manager_reporting_line',
                                checked,
                            )
                        }
                    />

                    <InputError
                        message={form.errors.product_manager_reporting_line}
                    />
                </SettingsSection>

                <SettingsSaveFooter
                    processing={form.processing}
                    dataTest="update-features-button"
                >
                    {t('Save')}
                </SettingsSaveFooter>
            </form>
        </>
    );
}
