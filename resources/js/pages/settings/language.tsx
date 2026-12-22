import { Head } from '@inertiajs/react';
import { useTranslation } from 'react-i18next';
import LanguageSwitcher from '@/components/language-switcher';
import SettingsSection from '@/components/organization-settings/settings-section';

export default function Language() {
    const { t } = useTranslation();

    return (
        <>
            <Head title={t('Language settings')} />
            <SettingsSection
                className="max-w-3xl"
                title={t('Language settings')}
                description={t(
                    'Choose the language used across the portal. The Desktop App uses the same setting.',
                )}
            >
                <LanguageSwitcher />
            </SettingsSection>
        </>
    );
}
