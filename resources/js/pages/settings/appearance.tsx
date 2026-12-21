import { Head } from '@inertiajs/react';
import { useTranslation } from 'react-i18next';
import AppearanceTabs from '@/components/appearance-tabs';
import SettingsSection from '@/components/organization-settings/settings-section';

export default function Appearance() {
    const { t } = useTranslation();

    return (
        <>
            <Head title={t('Appearance settings')} />
            <SettingsSection
                className="max-w-3xl"
                title={t('Appearance settings')}
                description={t(
                    'Update the appearance settings for your account',
                )}
            >
                <AppearanceTabs />
            </SettingsSection>
        </>
    );
}
